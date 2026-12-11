# Splecheh — WordPress Spellcheck Plugin

## What is it?
A WordPress plugin that runs spell checks across all articles and post types to surface spelling errors in a single view.

## Who's it for?
Editors and content managers who need to maintain writing quality across a WordPress site without reviewing each post individually.

## What it does
- Scans all posts and custom post types for spelling errors, per post language (Polylang / WPML aware), with Aspell.
- Flags double spaces (runs of 2+ spaces/tabs between words) in the same pass — invisible in the rendered page, but noise in the source.
- Lists all spellcheck issues in a central admin view; a Details page per post to fix, ignore or mark issues complete.
- Per-language **Ignore List** (words and phrases) and **Auto-Apply List** (word → replacement, fixed on every check).
- Background checks via WP-Cron, a dashboard widget with totals, and daily logs.
- Optional Interpunction Check: uses an LLM to fix punctuation and capitalization, sentence by sentence (see below).
- A REST API and an MCP server, so scripts and AI agents can do all of the above (see below).
- Admin menu accessible to editors (and above).

## How It Works

This section diagrams how each feature actually behaves in code. Node colors follow the project convention: **external systems / persistence** (Aspell, LLM providers, WordPress storage) are purple, **content-modifying actions** are green, and **report / output artifacts** are blue.

### Text Splitting (`Splecheh_ContentSplitter`)

Both checks start from the same tree-based split so text is never merged across a block boundary (issue #62). Each block-level element (`h1`–`h6`, `p`, `li`, `blockquote`, `td`/`th`, `div`, `pre`, `figcaption`, …) becomes one **chunk** carrying both its plain text (for spell check / sentence splitting) and its inner HTML (so inline `<strong>`/`<em>`/`<a>` formatting is preserved). A container that itself holds block children is recursed into; loose inline/text between blocks is flushed into its own anonymous chunk.

```mermaid
flowchart TD
    A[post_content HTML] --> B{Ignore Shortcodes<br/>enabled?}
    B -->|yes| C[strip_shortcodes:<br/>bracket literals → space]
    B -->|no| D[load HTML tree<br/>via DOMDocument / libxml]
    C --> D
    D --> E[walk children]
    E --> F{Node kind?}
    F -->|leaf block| G[emit chunk:<br/>tag + plain text + inner HTML]
    F -->|block with<br/>block children| H[recurse into element]
    F -->|inline / text node| I[buffer as loose inline run]
    H --> E
    I --> J[flush at next block boundary<br/>→ anonymous chunk]
    G --> K[ordered chunk list]
    J --> K
    K --> L[Spell Check:<br/>plain texts joined by a space]
    K --> M[Interpunction Check:<br/>sentences split per block, in order]

    classDef output fill:#0075ca,color:#fff
    class K,L,M output
```

### Writing Fixes Back

A fix always edits the raw `post_content` — inline formatting survives because the surrounding HTML is left untouched. The entry points differ in scope and in how they locate the text:

```mermaid
flowchart TD
    F1[Details: Fix one occurrence] --> R1[replace_occurrence<br/>locate via excerpt, replace 1]
    F2[Auto-Apply match on a run,<br/>or Details: Fix everywhere] --> R2[replace_all_occurrences<br/>every whole-word match<br/>in visible text]
    F3[Interpunction: Fix a sentence] --> R3[apply_fix<br/>literal, then whitespace-flexible]
    F4[Details: Fix a whitespace run] --> R4[replace_whitespace_run<br/>literal, first occurrence]
    R1 --> WP[(wp_update_post<br/>or report JSON update)]
    R2 --> WP
    R3 --> WP
    R4 --> WP
    WP --> V{find_unapplied_fixes<br/>re-read + re-split the saved post}
    V -->|text is there| DONE[mark resolved]
    V -->|missing| OPEN[leave unresolved,<br/>log + report to the user]

    classDef store fill:#6d28d9,color:#fff
    classDef act fill:#16a34a,color:#fff
    class WP store
    class R1,R2,R3,R4,DONE,OPEN act
```

Locating the text is the fragile part, so nothing is marked resolved on faith. `replace_occurrence()`, `apply_fix()` and `replace_whitespace_run()` all return `null` when the text isn't in the content any more, and after the write `find_unapplied_fixes()` re-reads the post and confirms each fix survived saving (kses, other plugins' content filters). Anything that fails either check stays unresolved and is reported on the Details page.

`replace_all_occurrences()` changes visible text only. Tags and their attributes (link and image addresses), HTML comments (block delimiters and their JSON data), shortcodes, `<pre>`/`<code>`/`<script>`/`<style>` and addresses or file names written in the text are masked first (`mask_for_replacement()`), so `lego → LEGO` never rewrites `/store/lego-batman`. Matching ignores case, and an all-lowercase replacement takes the found word's capitals (`match_case()`): with `leog → lego`, "Leog" becomes "Lego" and "LEOG" "LEGO"; a replacement with its own capitals (`LEGO`, `PDF`, `iPhone`) is written as stored. A match that already lies inside the replacement text is skipped, so a replacement containing its own word (`minetest → Luanti (Minetest)`) is not wrapped again on every run.

`apply_fix()` matches whitespace-flexibly on purpose: report sentences come from the splitter with every whitespace run collapsed to one space, so a literal search would miss a paragraph containing a double space or a line break mid-sentence. A sentence broken up by inline markup (`<strong>`, `<a>`) is still not matched — writing plain text back over markup would destroy it — and is reported as unapplied.

### Spell Check (`Splecheh_SpellCheckReport::run`)

Content is flattened via the splitter and checked against Aspell/pspell. The misspellings then go through the auto-apply list, the phrase filter, the double-space check and the word filters **in this order** before a JSON report is written to `wp-content/uploads/splecheh/` and the unresolved count is stored in post meta. Double spaces are looked for in the raw content (the plain text has them collapsed), re-read after auto-apply so its edits are included.

```mermaid
flowchart TD
    A[run post_id] --> B[prepare_text:<br/>splitter → plain text]
    B --> C{Empty text?}
    C -->|yes| Z[empty report]
    C -->|no| D[[Aspell / pspell lookup]]
    D --> E{Wordlist<br/>installed?}
    E -->|no| ERR[friendly missing-wordlist error]
    E -->|yes| F[misspelled words<br/>+ suggestions + example sentence]
    F --> G[apply_auto_fixes:<br/>replace + drop + audit log]
    G --> I[filter_term_ignored:<br/>phrases on the ignore list]
    I --> W{Double Spaces<br/>setting}
    Z --> W
    W -->|report| W1[find_whitespace_issues:<br/>add whitespace rows]
    W -->|fix| W2[collapse_whitespace_runs<br/>+ audit log]
    W -->|off| H
    W1 --> H
    W2 --> H
    H[filter_ignored_words:<br/>per-post meta + words on the list] --> R[save_report JSON]
    R --> M[(post meta:<br/>checked_at, version, issue_count)]

    classDef ext fill:#6d28d9,color:#fff
    classDef store fill:#6d28d9,color:#fff
    classDef act fill:#16a34a,color:#fff
    classDef output fill:#0075ca,color:#fff
    class D ext
    class M store
    class G,W2 act
    class R output
```

### Auto-Apply List (`Splecheh_AutoApplyList`)

A global, language-scoped store of `word → replacement` pairs (`splecheh_auto_apply_list` option), keyed by the post's resolved language code (Polylang → WPML → Settings/locale fallback). Entries are added from the Details page's "Fix everywhere in {language}" action, the Splecheh > Auto-Apply List page, or the REST/MCP `add_to_list`. On each run, a matching misspelling is rewritten everywhere in the post's visible text (see *Writing Fixes Back*), dropped from the report, and recorded in a **separate** `auto-apply-YYYY-MM-DD.log` audit log — applied on the next run/re-run/cron pass, not retroactively.

```mermaid
flowchart TD
    subgraph Add
      A1[Details: Fix everywhere in language] --> S[(splecheh_auto_apply_list<br/>option, per language)]
      A2[Auto-Apply List page: Add] --> S
    end
    subgraph Run
      B[flagged word on a run] --> C{lowercased word<br/>in pairs for this language?}
      C -->|no| K[keep as report error]
      C -->|yes| D[replace_all_occurrences<br/>in post_content]
      D --> E[(wp_update_post)]
      D --> L[[auto-apply-YYYY-MM-DD.log]]
      D --> P[drop from report]
    end
    S -.lookup by language.-> C

    classDef store fill:#6d28d9,color:#fff
    classDef act fill:#16a34a,color:#fff
    class S,E,L store
    class D act
```

### The Ignore Mechanisms

Both filter errors during a spell check run and are language-scoped, but they differ in reach:

- **Per-post ignore** — `_splecheh_ignored_words` post meta; only affects that one post ("Ignore in post").
- **Ignore list** — `splecheh_ignore_list` option, per language ("Ignore always" / Splecheh > Ignore List). Each entry is a word or a phrase:
  - a **word** ("gimp") is never flagged in a post of that language;
  - a **phrase** ("Steam Deck") stops its words being flagged where the whole phrase is in the sentence. Aspell flags each word separately, so an error is dropped when the flagged word is one of the phrase's words **and** the sentence contains every word of it; "Deck" on its own is still flagged.

Until 0.32.0 phrases had their own Term Ignore List (`splecheh_term_ignore_list`); it is merged into the Ignore List on the first request after the update.

```mermaid
flowchart TD
    E[flagged word + example sentence] --> A{word in per-post<br/>ignored list?}
    A -->|yes| DROP[drop from report]
    A -->|no| B{word on the ignore list<br/>for language?}
    B -->|yes| DROP
    B -->|no| C{word part of a listed phrase<br/>AND full phrase present<br/>in the sentence?}
    C -->|yes| DROP
    C -->|no| KEEP[keep as report error]

    M1[(_splecheh_ignored_words<br/>post meta)] -.-> A
    M2[(splecheh_ignore_list<br/>option)] -.-> B
    M2 -.-> C

    classDef store fill:#6d28d9,color:#fff
    classDef output fill:#0075ca,color:#fff
    class M1,M2 store
    class KEEP,DROP output
```

### Interpunction Check (`Splecheh_InterpunctionReport::run`)

An opt-in, LLM-based punctuation/capitalization check. It is gated on Spell Check being clean first (when "Require Spell Check First" is on), splits the post into sentences **per block**, sends them to the configured provider in chunks (default 5 sentences/call), keeps only sentences the model actually changed, and saves a report to `wp-content/uploads/splecheh-interpunction/`. A failed chunk still saves the chunks that already succeeded as a partial report.

```mermaid
flowchart TD
    A[run post_id] --> G{Require Spell Check First<br/>and post not clean?}
    G -->|yes| STOP[skip: no LLM call]
    G -->|no| B[split_content_into_sentences:<br/>per-block sentence split]
    B --> C[chunk sentences<br/>default 5 per call]
    C --> D{Provider type}
    D -->|Commandline| P1[[shell command<br/>JSON in → JSON out]]
    D -->|OpenAI| P2[[OpenAI API]]
    D -->|Claude| P3[[Anthropic API]]
    D -->|Gemini| P4[[Gemini API]]
    P1 --> E{chunk failed?}
    P2 --> E
    P3 --> E
    P4 --> E
    E -->|yes| PART[save succeeded chunks<br/>as partial report + return error]
    E -->|no| F[build_issues:<br/>keep only changed sentences]
    F --> H[filter_ignored_sentences:<br/>per-post + global]
    H --> R[save report JSON<br/>+ diff_highlight per issue]
    PART --> M[(post meta:<br/>checked_at, chunks_processed/total)]
    R --> M

    classDef ext fill:#6d28d9,color:#fff
    classDef store fill:#6d28d9,color:#fff
    classDef output fill:#0075ca,color:#fff
    class P1,P2,P3,P4 ext
    class M store
    class R,PART output
```

## Spell Check
Settings (Settings > Spell Check):
- **Post Types to Spellcheck** — which post types are checked (Posts and Pages by default).
- **Spell Check Language** — the language code used when a post's language can't be resolved (no Polylang/WPML); defaults to the site language. With Polylang or WPML each post is checked in its own language, and every list is per language.
- **Ignore Shortcodes** — on by default; shortcode literals are left out of the check.
- **Invalidate Spell Check on Plugin Version Change** — a report made by another plugin version counts as outdated, so the background check re-checks every post after an update (in addition to posts edited since their check).
- **Double Spaces** — `Report as issues` (default), `Fix automatically on every run` (collapsed and noted in the auto-apply log), or `Don't check`.
- **Background Spell Check** — Enable, Schedule Interval (default every hour) and Batch Size (default 50 posts per run): a WP-Cron task that checks posts never checked or outdated. "Run now" on the Spell Check page runs one batch at once. See the Help page for a real cron job.

Admin pages (menu **Splecheh**, for editors and above): **Spell Check** (all posts with their state, Run Now / Re-run, bulk runs) and its **Details** page per post (Fix, Fix everywhere, Ignore in post, Ignore always, Mark complete), **Interpunction Check** (when enabled), **Ignore List** (its add form, also on the Spell Check list and Details pages, starts with the admin language filter's language, or the article's on Details), **Auto-Apply List**, **Split Test** (previews how a post is split into chunks; changes nothing), **Logs** (daily logs, including the separate auto-apply log) and **Help**. A **dashboard widget** shows the totals: spelling errors, posts with errors and ignored words.

## Interpunction Check
Interpunction Check is a separate, opt-in feature (Settings > Interpunction Check, disabled by default) that reviews punctuation and capitalization using an LLM instead of a dictionary — sentence by sentence, with the same Run Now/Re-run, report/status tracking, and Details page (Fix / Ignore in post / Mark Complete) as Spell Check. There is no "Ignore always" here — unlike a misspelled word, a flagged sentence won't recur verbatim in another post.

Settings:
- **Enable Interpunction Check** — shows the "Interpunction Check" page in the admin menu.
- **Require Spell Check First** — enabled by default; skips Interpunction Check for a post (Run Now, bulk runs, background check) until its Spell Check is up to date with zero unresolved issues. Applying an interpunction fix re-runs Spell Check for that post automatically, so the fix's own edit never leaves the post blocked — and a spelling error introduced by the fix is caught immediately.
- **Type** — how the request is made: `Commandline - Local model`, `OpenAI`, `Claude`, or `Gemini`.
- **Commandline Command** — shown only for the Commandline type (see contract below); defaults to the bundled `tools/llm-wrapper.php`, which calls the `claude` CLI unless the Local Model dropdown below selects an Ollama model.
- **Local Model (via wrapper)** — shown only for the Commandline type; picks an Ollama model (Qwen 2.5 3B/7B/14B/32B) to append to the Commandline Command as `--provider ollama --model <selection>`. Left on its default, the command runs as typed (`claude`). See [`tools/README.md`](tools/README.md) for setup.
- **Endpoint** — optional override of the default API URL; shown only for OpenAI/Claude/Gemini.
- **Access Key** — API token for OpenAI/Claude/Gemini; not needed (or stored) for Commandline.
- **Prompt** — instruction sent to the LLM; defaults to `You are a professional {language} editor. Your only task is to fix the punctuation and capitalization of the provided text. Keep the original text content exactly as is. Output only the corrected text.` — `{language}` is replaced with the post's language.
- **Sentence Chunk Size** — how many sentences are sent per LLM call (default 5, 0 disables chunking); see below for why this exists. Also filterable via `splecheh_interpunction_chunk_size`, which takes precedence over this field.
- **Command Timeout (seconds)** — shown only for the Commandline type; how long one call may take before it is killed and reported as an error (default 60). Also filterable via `splecheh_interpunction_command_timeout`, which takes precedence over this field. When the command runs the bundled `tools/llm-wrapper.php`, the wrapper is passed this value minus 5 seconds as `--timeout` (unless the command already sets its own), so the two timeouts can't drift apart. A browser-triggered Run Now is additionally bound by `max_execution_time`, PHP-FPM's `request_terminate_timeout`, and the web server's proxy/FastCGI read timeout — all of which must exceed this value for a longer timeout to take effect.
- **Background Interpunction Check** — Enable, Schedule Interval (default every 10 minutes), and Batch Size (default 1 post per run) for an automatic WP-Cron check of outdated posts, mirroring Background Spell Check.

A post's sentences are sent to the provider in chunks, not all in one call — a real post can have far more sentences than the Settings page "Test" button's small sample, and a single call for dozens of sentences can need much longer than any reasonable timeout, especially for a CLI/local model. Chunking keeps each call's timeout meaningful and means one slow/failing chunk doesn't necessarily require redoing the whole post; the trade-off is that a large post now takes several sequential calls (and correspondingly longer in total) instead of one — see `tools/README.md` for measured per-call timings you can use to size the chunk value for your setup.

### Commandline contract
For the Commandline type, Splecheh runs the configured shell command with a single, shell-escaped argument: a JSON object `{"language": "...", "prompt": "...", "sentences": ["...", ...]}` — one chunk's worth of sentences per call, not necessarily the whole post (see chunking above). This keeps API keys out of WordPress — the script owns its own credentials (e.g. to call a locally-hosted model).

The Commandline Command field is the command itself (e.g. `claude -p`) — it does **not** support `{prompt}`-style placeholders. The JSON payload above (including the prompt) is always appended as a single shell-escaped trailing argument, never interpolated into the command string.

The script must print a JSON array to stdout, one item per input sentence and in the same order:

```
[{"original": "...", "fixed": "...", "explanation": "..."}, ...]
```

The process is run with a timeout (the **Command Timeout (seconds)** setting, 60 by default, also filterable via `splecheh_interpunction_command_timeout`, which takes precedence); a command that hangs or exceeds the timeout fails with a clear error instead of hanging the request.

A non-zero exit code is treated as a failure, with stderr shown as the error message. See [`bin/interpunction-check.sh`](bin/interpunction-check.sh) for a working (dummy, pass-through) reference implementation of this contract, or [`tools/llm-wrapper.php`](tools/llm-wrapper.php) for a real one that calls `claude`, `gemini`, or `codex` (CLIs), or a local Ollama model — see [`tools/README.md`](tools/README.md) for setup, including `tools/local-model.sh` to start/stop a local Ollama server.

OpenAI/Claude/Gemini are called directly via `wp_remote_post` (no composer SDK) using each provider's default chat/completion endpoint.

## Aspell dependency
Spell checking is performed by [`tigitz/php-spellchecker`](https://github.com/tigitz/php-spellchecker), which shells out to the system `aspell` command (or uses the PHP `pspell` extension, when installed, which is itself backed by Aspell). Each language needs its own Aspell wordlist package installed on the server — it is **not** bundled with the plugin or with Aspell itself.

If a post's language has no wordlist installed, spell checking fails with an error like:

```
No word lists can be found for the language "lv".
```

Splecheh detects this before running the check and shows a message naming the missing language and the command to fix it, instead of a raw error. To install a wordlist (replace `lv` with the language code shown in the message):

```
sudo apt-get update
sudo apt-get install aspell-<language-code>
```

For example, `sudo apt-get install aspell-lv` installs the Latvian dictionary. Available packages vary by OS; on Debian/Ubuntu, search with `apt-cache search aspell-`.

## REST API and MCP server
Everything the admin screens do is also under `/wp-json/splecheh/v1/`, for scripts and AI agents, and `mcp/` holds an MCP server that exposes it as tools for Claude Code, Claude Desktop or any other MCP client. The admin **Help** page (Splecheh > Help > REST API and MCP Server) has the same guide with this site's own URLs and paths filled in.

### How it works
- The MCP server is a small Node program. It does not run on the website: the AI client starts it on the computer the agent works on and talks to it over stdio.
- The agent never logs in. The MCP server does, on its behalf: every tool call becomes a REST request signed with a WordPress username and **Application Password** from its config file.
- WordPress treats those requests like that user working in the admin: the same capability checks, the same code as the buttons (`Splecheh_Actions` is shared by the admin-ajax handlers and the REST routes), revisions under that user's name, the usual Splecheh logs. Revoking the Application Password switches the agent off.

### Which user and role
Use a **separate user** for the agent (e.g. `splecheh-bot`), so its edits are recognisable in revisions and it can be switched off on its own.

| Role | What the agent can do |
|---|---|
| **Editor (recommended)** | Everything except running a background batch: list and read posts, run both checks, fix and ignore issues on any post, edit the ignore / auto-apply lists, take and submit interpunction tasks. |
| Administrator | Also "Run now" of a background batch. Only needed for that: an administrator's Application Password can change anything on the site through the REST API. |
| Author / Contributor | Not suitable: only their own posts. |

Routes check `edit_posts` to look and to edit the lists, `edit_post` for the post they act on, and `manage_options` for a background batch. Fixes are written into published posts at once, like the Fix button; submitted interpunction results never change a post on their own.

### Setup
1. Create the user with the Editor role (Users > Add New).
2. In its profile, under **Application Passwords**, add one (e.g. "Splecheh MCP") and copy it — it is shown once. Application Passwords need HTTPS (or environment type `local`); a security or 2FA plugin may have switched them off.
3. Get the server onto the agent's computer: **Download MCP server** on the Help page (Splecheh > Help > REST API and MCP Server) gives `splecheh-mcp-<version>.zip` (`Splecheh_McpDownload`): `server.js`, `package.json`, `package-lock.json`, a README with the site's own setup commands, and `<host>.json.example`, a config template with the site's address and an empty login. It needs `edit_posts` and a nonce; no password is ever put into it. The plugin's `mcp/` folder works the same. Then (Node 18+): `cd ~/splecheh-mcp && npm install`.
4. Put the login in a file only you can read:
   ```bash
   mkdir -p ~/.config/splecheh-mcp
   cp ~/splecheh-mcp/example.com.json.example ~/.config/splecheh-mcp/example.com.json
   chmod 600 ~/.config/splecheh-mcp/example.com.json
   # then fill in: {"url": "https://example.com", "username": "splecheh-bot", "password": "xxxx xxxx xxxx xxxx xxxx xxxx"}
   ```
   `SPLECHEH_URL`, `SPLECHEH_USERNAME` and `SPLECHEH_APP_PASSWORD` work instead of the file. Keep the password out of git.
5. Register it (Claude Code; other clients take the same command and variable):
   ```bash
   claude mcp add splecheh -e SPLECHEH_CONFIG=~/.config/splecheh-mcp/example.com.json -- node ~/splecheh-mcp/server.js
   ```
   One server per site (`splecheh-live`, `splecheh-local`, …), each with its own config file.
6. Ask the agent for the Splecheh status. `HTTP 401`: wrong username or password. `HTTP 403`: the role may not do that.
7. After updating the plugin, download the server again, run `npm install`, and restart it in the client (Claude Code: `/mcp` → reconnect) so it loads the new tool definitions.

### Tools
`splecheh_status`, `list_posts`, `get_post`, `run_check`, `fix_issues`, `ignore_issues`, `mark_complete`, `get_list`, `add_to_list`, `remove_from_list`, `run_background_batch`, `get_next_interpunction_task`, `submit_interpunction_task`.

### Letting an agent do the Interpunction Check
Instead of the site calling the configured LLM, the agent can check posts itself (Interpunction Check must be enabled; the Type setting does not matter):
1. `get_next_interpunction_task` hands out the next post from the background task's queue (never checked or outdated, with a clean Spell Check when that is required), or a named post, as numbered sentences with instructions and a token. The post is reserved for that agent for 30 minutes.
2. `submit_interpunction_task` sends back only the sentences that need a fix (`index`, the whole corrected `fixed` sentence, `explanation`); an empty list means the post is fine.
3. Splecheh saves it as the post's report (provider `agent`, the model the agent names). The post is not changed: the issues wait on the Interpunction Details page, or for `fix_issues`.
4. An answer to a post edited after the task was handed out is refused (409), so a fix is never matched to the wrong sentence.

### REST routes
| Route | What it does |
|---|---|
| `GET /status` | Settings, totals and the background tasks |
| `GET /posts?check=&status=&search=&post_type=&per_page=&page=` | Posts with their check state; `status` is `issues` (default, most issues first), `clean`, `checked`, `unchecked` or `any` |
| `GET /posts/{id}` | The post's issues for both checks, each with its `index` |
| `POST /posts/{id}/{check}/run` | Runs the check now (`check` is `spellcheck` or `interpunction`) |
| `POST /posts/{id}/{check}/fix` | `{"items": [{"index": 0, "replacement": "…"}]}` (spellcheck) or `[{"index": 0, "fixed": "…"}]` (interpunction); left out, the suggestion is used. `"everywhere": true` is "Fix everywhere" |
| `POST /posts/{id}/{check}/ignore` | `{"indices": [0, 2]}`; spellcheck also takes `"scope": "language"` ("Ignore always") |
| `POST /posts/{id}/{check}/complete` | "Mark complete" |
| `GET /lists/{ignore\|auto-apply}?language=` | A list, per language |
| `POST /lists/{list}/add`, `/remove` | `{"language": "lv", "word": "…"}` (ignore: a word or a phrase; + `"replacement"` for auto-apply) |
| `POST /background/{check}/run` | One background batch now (administrators) |
| `GET /interpunction/next?post_id=` | The next post waiting for an interpunction check, for an agent to check itself |
| `POST /posts/{id}/interpunction/submit` | The agent's answer: `{"token": "…", "changes": [{"index": 1, "fixed": "…", "explanation": "…"}], "model": "…"}` |

Issue indexes point into the saved report, and a run replaces the report: read the post again after a run before fixing. Keep `mcp/` in release builds: the Help page's download packs it from there.

## Support
This is a free, open-source plugin. Support is limited and provided on a best-effort basis.

The plugin is built for specific project needs. There is no guarantee it will work on all configurations.

## Development
Built with the assistance of [CodeRabbit](https://coderabbit.ai) for code review and [Claude Code](https://claude.ai/code) for implementation.

Run `composer install` to pull in dev dependencies (PHPUnit), then `composer test` to run the test suite, once each with a fake WPML, a fake Polylang and neither (`LANG_BACKEND=wpml|polylang|none vendor/bin/phpunit` runs one). The committed `vendor/` folder is production-only (no dev dependencies), so the plugin works as-is without running Composer.

## Change log
Only the most recent release is listed here — see [CHANGELOG.md](CHANGELOG.md) for the full history.

### --- 0.35.2 ---
- **Ignore List entries with punctuation now ignore.** A phrase with a colon, an ampersand or an apostrophe ("Transformers: Battlegrounds", "LEGO Batman 2: DC Super Heroes", "Sonic & All-Stars Racing Transformed Collection", "Teenage Mutant Ninja Turtles: Shredder's Revenge") never matched, so its words stayed flagged: `Splecheh_SpellCheckReport::is_term_ignored()` looked for each of the term's words with `\b…\b`, and a word boundary cannot sit next to `:` or `&`. It now compares words, not raw text: the new `word_tokens()` splits the flagged word, the term and the sentence into lowercase runs of letters and digits (an inner apostrophe kept), so punctuation in a term is not something to find, and a curly ’ matches a straight ' (`normalize_apostrophes()`, also used by the single-word match in `filter_ignored_words()`). `contains_whole_word()` is gone.
- **An entry without a space but with a dot or hyphen ("gudlenieks.lv", "x-box") now ignores its parts.** Aspell splits it and flags "Gudlenieks" + "lv", or "Box"; the single-word match compared the whole entry with one word and never matched. `filter_term_ignored()` now passes every entry to `is_term_ignored()`, which treats any entry of two or more words as a phrase.
- **Hyphenated words are no longer misspellings when every part is a word** ("что-то", "черно-белый", "по-разному", "какие-либо"). The Russian checker keeps such a word whole and its wordlist lacks most of them: on live they were 111 of the 607 Russian issues. `Splecheh_SpellCheckReport::accept_hyphenated_compounds()` accepts a word with a hyphen when the checker knows each part; a typo in any part, or a dangling hyphen, is still reported. All parts are checked in one call, in every language.
- On live these two left 38 flagged words in 7 posts that the list should have dropped. Re-run the check (or wait for the background task) for those reports to update.
- Tests: `TermIgnoreMatchTest` covers colons, a number before a colon, `&`, straight and curly apostrophes, non-ASCII letters, a missing colon in the text, dotted and hyphenated entries, and a partial punctuated term still flagged; `HyphenatedCompoundTest` covers hyphenated words. 248 green with each language backend.

> This project is maintained with the assistance of [Claude Code](https://claude.ai/code) and [CodeRabbit](https://coderabbit.ai).
