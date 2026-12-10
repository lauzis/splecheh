<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Help', 'splecheh' ); ?></h1>

	<h2><?php esc_html_e( 'Table of Contents', 'splecheh' ); ?></h2>
	<ul style="list-style:disc;padding-left:1.5em;">
		<li>
			<a href="#spell-check"><?php esc_html_e( 'Spell Check', 'splecheh' ); ?></a>
			<ul style="list-style:circle;padding-left:1.5em;">
				<li><a href="#spell-check-settings"><?php esc_html_e( 'Settings', 'splecheh' ); ?></a></li>
				<li><a href="#ignore-and-auto-apply-lists"><?php esc_html_e( 'Ignore List and Auto-Apply List', 'splecheh' ); ?></a></li>
				<li><a href="#double-spaces"><?php esc_html_e( 'Double Spaces', 'splecheh' ); ?></a></li>
			</ul>
		</li>
		<li><a href="#spell-check-vs-interpunction-check"><?php esc_html_e( 'Spell Check vs Interpunction Check', 'splecheh' ); ?></a></li>
		<li>
			<a href="#interpunction-check"><?php esc_html_e( 'Interpunction Check', 'splecheh' ); ?></a>
			<ul style="list-style:circle;padding-left:1.5em;">
				<li><a href="#commandline-contract"><?php esc_html_e( 'Commandline Contract', 'splecheh' ); ?></a></li>
				<li><a href="#running-a-local-model"><?php esc_html_e( 'Running a Local Model', 'splecheh' ); ?></a></li>
			</ul>
		</li>
		<li>
			<a href="#rest-api-and-mcp"><?php esc_html_e( 'REST API and MCP Server', 'splecheh' ); ?></a>
			<ul style="list-style:circle;padding-left:1.5em;">
				<li><a href="#mcp-how-it-works"><?php esc_html_e( 'How It Works', 'splecheh' ); ?></a></li>
				<li><a href="#mcp-user-and-role"><?php esc_html_e( 'Which User and Role', 'splecheh' ); ?></a></li>
				<li><a href="#mcp-setup"><?php esc_html_e( 'Setup', 'splecheh' ); ?></a></li>
				<li><a href="#mcp-tools"><?php esc_html_e( 'Tools', 'splecheh' ); ?></a></li>
				<li><a href="#mcp-agent-interpunction"><?php esc_html_e( 'Letting an Agent Do the Interpunction Check', 'splecheh' ); ?></a></li>
				<li><a href="#mcp-rest-routes"><?php esc_html_e( 'REST Routes', 'splecheh' ); ?></a></li>
			</ul>
		</li>
		<li>
			<a href="#setting-up-a-real-cron-job"><?php esc_html_e( 'Setting Up a Real Cron Job', 'splecheh' ); ?></a>
			<ul style="list-style:circle;padding-left:1.5em;">
				<li><a href="#step-1-disable-wp-cron"><?php esc_html_e( 'Step 1 — Disable WP-Cron', 'splecheh' ); ?></a></li>
				<li><a href="#step-2-add-a-system-cron-entry"><?php esc_html_e( 'Step 2 — Add a System Cron Entry', 'splecheh' ); ?></a></li>
				<li><a href="#why-real-cron"><?php esc_html_e( 'Why Real Cron?', 'splecheh' ); ?></a></li>
			</ul>
		</li>
	</ul>

	<h2 id="spell-check"><?php esc_html_e( 'Spell Check', 'splecheh' ); ?></h2>

	<p>
		<?php esc_html_e( 'Spell Check runs Aspell over the text of each post, in the post\'s own language when Polylang or WPML is used. The Spell Check page lists every post with its state; the Details page of a post lists its issues, where each can be fixed (in this post, or everywhere in the language), ignored (in this post, or always in the language), or the whole post marked complete.', 'splecheh' ); ?>
	</p>

	<h3 id="spell-check-settings"><?php esc_html_e( 'Settings', 'splecheh' ); ?></h3>
	<ul style="list-style:disc;padding-left:1.5em;">
		<li><?php esc_html_e( 'Post Types to Spellcheck — which post types are checked (Posts and Pages by default).', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'Spell Check Language — used when a post\'s language can\'t be resolved (no Polylang or WPML); defaults to the site language.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'Ignore Shortcodes — on by default; shortcodes are left out of the check.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'Invalidate Spell Check on Plugin Version Change — a report made by another plugin version counts as outdated, so the background check goes over every post again after an update.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'Double Spaces — see below.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'Background Spell Check — checks posts that were never checked or are outdated, a batch at a time (default 50 posts every hour). "Run now" on the Spell Check page runs one batch at once. For a reliable schedule, set up a real cron job (below).', 'splecheh' ); ?></li>
	</ul>

	<h3 id="ignore-and-auto-apply-lists"><?php esc_html_e( 'Ignore List and Auto-Apply List', 'splecheh' ); ?></h3>
	<p>
		<?php esc_html_e( 'Both lists are kept per language and apply to every post in that language from its next check.', 'splecheh' ); ?>
	</p>
	<ul style="list-style:disc;padding-left:1.5em;">
		<li><?php esc_html_e( 'Ignore List — words and phrases that are correct. A word (e.g. "gimp") is never flagged. A phrase (e.g. "Steam Deck") stops its words being flagged where the whole phrase is in the sentence; "Deck" on its own is still flagged. Add with "Ignore always" on the Details page, or with the "Add to the Ignore List" form on the Spell Check list, the Details page or the Ignore List page (it starts with the language picked in the admin language filter; on the Details page, the article language).', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'Auto-Apply List — a misspelled word and its replacement; every check fixes it in the post automatically and notes it in the auto-apply log. Add with "Fix everywhere" on the Details page, or on the Auto-Apply List page. Only the visible text is changed: link and image addresses, other HTML attributes, block settings, shortcodes, code and addresses written in the text are left alone. Capitals are kept: with "leog → lego", "Leog" becomes "Lego" and "LEOG" becomes "LEGO"; a replacement written with its own capitals ("LEGO", "PDF") is used exactly as written. Choose pairs with care — a wrong pair changes every post of the language.', 'splecheh' ); ?></li>
	</ul>

	<h3 id="double-spaces"><?php esc_html_e( 'Double Spaces', 'splecheh' ); ?></h3>

	<p>
		<?php esc_html_e( 'Spell Check flags two kinds of issue, shown in the "Type" column on the Details page: "spelling" for a word Aspell does not recognise, and "whitespace" for a run of two or more spaces or tabs between two words.', 'splecheh' ); ?>
	</p>

	<p>
		<?php esc_html_e( 'A double space is invisible to readers — HTML collapses whitespace when the page is rendered — but it is still noise in the source, and it breaks Interpunction Check\'s sentence matching, because sentences are stored with their whitespace normalized. For that reason the run is shown as ␣␣ in the table, since it would otherwise look exactly like a correct single space. The Replacement field is pre-filled with the collapsed text, so fixing one is a single click.', 'splecheh' ); ?>
	</p>

	<p>
		<?php esc_html_e( 'The Settings > Spell Check > "Double Spaces" option decides what happens to them: "Report as issues" (the default) lists them for review, "Fix automatically on every run" collapses them during each spell check without asking and notes the count in the auto-apply log, and "Don\'t check" skips them entirely. Fixing one row collapses every occurrence of that pair in the post, since identical pairs are listed once.', 'splecheh' ); ?>
	</p>

	<p>
		<?php esc_html_e( 'Never flagged as whitespace issues: spacing inside <pre> and <code> blocks (where it is deliberate), shortcodes, HTML comments, tag attributes, and the indentation and line breaks of the block markup itself. "Fix everywhere" and "Ignore always" are not offered for these rows either — a stray double space is noise in one post, not a word worth adding to a language-wide list. "Ignore in post" works as usual.', 'splecheh' ); ?>
	</p>

	<h2 id="spell-check-vs-interpunction-check"><?php esc_html_e( 'Spell Check vs Interpunction Check', 'splecheh' ); ?></h2>

	<p>
		<?php esc_html_e( 'Spell Check is done purely in code — Aspell, a local dictionary lookup — so it is effectively free: no API calls, no LLM, negligible compute per post. Interpunction Check calls an LLM (a local model or a paid API) for every batch of sentences, which is comparatively slow and, for paid providers, has a real cost per request.', 'splecheh' ); ?>
	</p>

	<p>
		<?php esc_html_e( 'This is why Interpunction Check has a "Require Spell Check First" setting, on by default: since Spell Check is basically free to run, it makes sense to make sure a post\'s spelling is already clean before spending the much more expensive Interpunction Check on it.', 'splecheh' ); ?>
	</p>

	<h2 id="interpunction-check"><?php esc_html_e( 'Interpunction Check', 'splecheh' ); ?></h2>

	<p>
		<?php esc_html_e( 'Interpunction Check uses an LLM to fix punctuation and capitalization, sentence by sentence, separately from the aspell-based Spell Check. It is off by default — enable it under Settings > Interpunction Check.', 'splecheh' ); ?>
	</p>

	<p><?php esc_html_e( 'Settings:', 'splecheh' ); ?></p>
	<ul style="list-style:disc;padding-left:1.5em;">
		<li><?php esc_html_e( 'Enable Interpunction Check — shows the "Interpunction Check" page in the menu.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'Require Spell Check First — on by default; skips a post for Interpunction Check until its Spell Check is up to date with zero unresolved issues. Applying an interpunction fix re-runs Spell Check for that post automatically, so a fix never blocks the post by making its own Spell Check outdated — and a spelling error introduced by the fix is caught right away.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'Type — how the request is made: Commandline (local model/script), OpenAI, Claude, or Gemini.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'Commandline Command — shown only for the Commandline type; defaults to the bundled tools/llm-wrapper.php (see below).', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'Local Model (via wrapper) — Commandline type only; picks a local Ollama model for the wrapper (see Running a Local Model).', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'Endpoint — optional override of the default API URL; shown only for OpenAI/Claude/Gemini.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'Access Key — API token for OpenAI/Claude/Gemini; not needed for Commandline.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'Prompt — instruction sent to the LLM; use {language} as a placeholder for the post\'s language.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'Sentence Chunk Size — how many sentences are sent per LLM call (default 5; 0 sends the whole post in one call). Smaller chunks keep each call within the timeout.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'Command Timeout (seconds) — Commandline type only; how long one call may take before it is killed and reported as an error (default 60). Raise it if a chunk legitimately needs longer, but remember a browser-triggered Run Now is also bound by the server\'s own limits (PHP max_execution_time, PHP-FPM request_terminate_timeout, the web server\'s proxy/FastCGI read timeout). Lowering the Sentence Chunk Size is usually the better fix for timeouts.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'Background Interpunction Check — like Background Spell Check: checks posts never checked or outdated, a batch at a time (default 1 post every 10 minutes).', 'splecheh' ); ?></li>
	</ul>

	<h3 id="commandline-contract"><?php esc_html_e( 'Commandline Contract', 'splecheh' ); ?></h3>

	<p>
		<?php esc_html_e( 'For the Commandline type, Splecheh runs the configured shell command with a single argument: a JSON object of the shape {language, prompt, sentences}. This keeps API keys out of WordPress — the script is responsible for its own credentials.', 'splecheh' ); ?>
	</p>

	<p><?php esc_html_e( 'The script must print a JSON array to stdout, one item per input sentence and in the same order:', 'splecheh' ); ?></p>

	<pre style="background:#1e1e1e;color:#d4d4d4;padding:1em;border-radius:4px;font-size:13px;overflow:auto;">[{"original": "...", "fixed": "...", "explanation": "..."}, ...]</pre>

	<p>
		<?php esc_html_e( 'A non-zero exit code is treated as a failure, with stderr shown as the error message. See bin/interpunction-check.sh in the plugin folder for a working (dummy) reference implementation of this contract.', 'splecheh' ); ?>
	</p>

	<h3 id="running-a-local-model"><?php esc_html_e( 'Running a Local Model', 'splecheh' ); ?></h3>

	<p>
		<?php esc_html_e( 'The bundled tools/llm-wrapper.php Commandline script (the default) can call either the claude CLI or a local Ollama model instead of a paid API — useful if you\'d rather not send post content to a third party, or want to avoid API costs. To run a model locally:', 'splecheh' ); ?>
	</p>

	<ol style="padding-left:1.5em;">
		<li><?php esc_html_e( 'Install Ollama and pull a model, e.g.:', 'splecheh' ); ?>
			<pre style="background:#1e1e1e;color:#d4d4d4;padding:1em;border-radius:4px;font-size:13px;overflow:auto;">curl -fsSL https://ollama.com/install.sh | sh
ollama pull qwen2.5:7b</pre>
		</li>
		<li><?php esc_html_e( 'Start the model server with the bundled helper script (or rely on Ollama\'s own systemd service, if it installed one):', 'splecheh' ); ?>
			<pre style="background:#1e1e1e;color:#d4d4d4;padding:1em;border-radius:4px;font-size:13px;overflow:auto;">wp-content/plugins/splecheh/tools/local-model.sh start --model qwen2.5:7b</pre>
		</li>
		<li><?php esc_html_e( 'In Settings > Interpunction Check, leave Commandline Command as the default tools/llm-wrapper.php, and pick your model from the "Local Model (via wrapper)" dropdown — it appends --provider ollama --model <selection> to the command automatically.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'Raise the timeout for real posts (a single test sentence is fast, but a whole post needs much longer): set "Command Timeout (seconds)" above — it is passed through to the wrapper automatically, so there is no second value to keep in sync.', 'splecheh' ); ?></li>
	</ol>

	<p>
		<?php esc_html_e( 'Pick a model size that\'s actually fast enough for your hardware, not just one that fits in RAM — without a GPU with enough VRAM, larger models can be far too slow to be practical for this feature. See tools/README.md in the plugin folder for measured speeds per model size, the full env var reference, and tools/benchmark.sh to compare providers/models on your own server.', 'splecheh' ); ?>
	</p>

	<p>
		<?php esc_html_e( 'Note: the Qwen models offered in the "Local Model" dropdown are more proof-of-concept than production-ready. Testing so far has focused on speed, using short English example sentences — quality on real content in smaller/less-common languages hasn\'t been specifically verified and could be worse than with claude or a hosted API. Test against your own posts (Settings > Interpunction Check > Test button) before relying on a local model for a non-English site.', 'splecheh' ); ?>
	</p>

	<?php
	$splecheh_pre    = 'background:#1e1e1e;color:#d4d4d4;padding:1em;border-radius:4px;font-size:13px;overflow:auto;';
	$splecheh_rest   = rest_url( 'splecheh/v1' );
	$splecheh_cfg    = '~/.config/splecheh-mcp/' . Splecheh_McpDownload::config_name();
	?>
	<h2 id="rest-api-and-mcp"><?php esc_html_e( 'REST API and MCP Server', 'splecheh' ); ?></h2>

	<p>
		<?php esc_html_e( 'Everything these screens do can also be done from outside the admin: through the REST API at the address below, or by an AI agent (Claude Code, Claude Desktop or any other MCP client) through the MCP server that comes with the plugin. The agent can list posts with issues, read them, run the checks, fix or ignore issues, edit the word lists — and do the Interpunction Check itself, instead of the LLM configured above.', 'splecheh' ); ?>
	</p>
	<pre style="<?php echo esc_attr( $splecheh_pre ); ?>"><?php echo esc_html( $splecheh_rest ); ?></pre>

	<h3 id="mcp-how-it-works"><?php esc_html_e( 'How It Works', 'splecheh' ); ?></h3>

	<ol style="padding-left:1.5em;">
		<li><?php esc_html_e( 'The MCP server is a small Node program in the plugin\'s mcp/ folder. It does not run on the website: the AI client starts it on the computer the agent works on and talks to it over standard input/output. Nothing has to be installed or opened on the web server for it.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'The agent never logs in. The MCP server does, on the agent\'s behalf: every tool call becomes a REST request to this site, signed with the username and Application Password from the server\'s config file.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'WordPress treats those requests like that user working in the admin: the same permission checks apply, and the same code runs as when the buttons on these pages are clicked. Post changes are saved as revisions under that user\'s name, and the Splecheh logs record them as usual.', 'splecheh' ); ?></li>
	</ol>
	<p>
		<?php esc_html_e( 'So the agent can do exactly what that user can do — no more. To stop it, revoke the Application Password (or delete the user); the config file is then useless.', 'splecheh' ); ?>
	</p>

	<h3 id="mcp-user-and-role"><?php esc_html_e( 'Which User and Role', 'splecheh' ); ?></h3>

	<p>
		<?php esc_html_e( 'Create a separate user for the agent (for example "splecheh-bot") rather than using your own account. Its edits then show its name in the post revisions, and it can be switched off without touching anybody else\'s login.', 'splecheh' ); ?>
	</p>

	<table class="widefat striped" style="max-width:900px;">
		<thead>
			<tr>
				<th><?php esc_html_e( 'Role', 'splecheh' ); ?></th>
				<th><?php esc_html_e( 'What the agent can do', 'splecheh' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<tr>
				<td><strong><?php esc_html_e( 'Editor (recommended)', 'splecheh' ); ?></strong></td>
				<td><?php esc_html_e( 'Everything except "Run now" of a background batch: list and read posts, run both checks, fix and ignore issues on any post, edit the Ignore and Auto-Apply lists, take and submit interpunction tasks.', 'splecheh' ); ?></td>
			</tr>
			<tr>
				<td><?php esc_html_e( 'Administrator', 'splecheh' ); ?></td>
				<td><?php esc_html_e( 'Everything, including running a background batch. Only needed for that — and an administrator\'s Application Password can change anything on the site through the REST API (users, plugins, settings), so prefer Editor.', 'splecheh' ); ?></td>
			</tr>
			<tr>
				<td><?php esc_html_e( 'Author / Contributor', 'splecheh' ); ?></td>
				<td><?php esc_html_e( 'Not suitable: they can only work on their own posts, so most posts answer "not allowed".', 'splecheh' ); ?></td>
			</tr>
		</tbody>
	</table>

	<p>
		<?php esc_html_e( 'Fixes the agent applies are written into published posts straight away, exactly like the Fix button. If a person should review every change first, let the agent only run checks, submit interpunction tasks and ignore issues, and do the fixing yourself on the Details pages — submitted interpunction results never change a post on their own.', 'splecheh' ); ?>
	</p>

	<h3 id="mcp-setup"><?php esc_html_e( 'Setup', 'splecheh' ); ?></h3>

	<ol style="padding-left:1.5em;">
		<li>
			<?php esc_html_e( 'Create the user (Users > Add New) with the Editor role. WordPress requires an e-mail address, but nothing is ever sent to it.', 'splecheh' ); ?>
		</li>
		<li>
			<?php esc_html_e( 'Edit that user\'s profile and, under "Application Passwords", add one named e.g. "Splecheh MCP". Copy the password: WordPress shows it only once. Application Passwords only work over HTTPS (or on a site whose environment type is "local"), and a security or two-factor plugin may have switched them off — allow them for this user if the section is missing.', 'splecheh' ); ?>
		</li>
		<li>
			<?php esc_html_e( 'Download the MCP server to the computer the agent runs on and unzip it, for example into your home folder. The zip holds the server, a README with these steps, and a config template with this site\'s address already filled in (never a password).', 'splecheh' ); ?>
			<p><a class="button button-primary" href="<?php echo esc_url( Splecheh_McpDownload::url() ); ?>"><?php esc_html_e( 'Download MCP server', 'splecheh' ); ?></a></p>
			<?php esc_html_e( 'Then install its dependencies once (Node 18 or newer):', 'splecheh' ); ?>
			<pre style="<?php echo esc_attr( $splecheh_pre ); ?>">cd ~/splecheh-mcp &amp;&amp; npm install</pre>
			<?php esc_html_e( 'The mcp/ folder of any copy of the plugin works the same way, if you have one on that computer.', 'splecheh' ); ?>
		</li>
		<li>
			<?php esc_html_e( 'Copy the config template to a place only you can read, then fill in the user\'s login as "username" and the Application Password as "password":', 'splecheh' ); ?>
			<pre style="<?php echo esc_attr( $splecheh_pre ); ?>">mkdir -p ~/.config/splecheh-mcp
cp ~/splecheh-mcp/<?php echo esc_html( Splecheh_McpDownload::config_name() ); ?>.example <?php echo esc_html( $splecheh_cfg ); ?>

chmod 600 <?php echo esc_html( $splecheh_cfg ); ?></pre>
			<pre style="<?php echo esc_attr( $splecheh_pre ); ?>"><?php echo esc_html( '{"url": "' . home_url() . '", "username": "splecheh-bot", "password": "xxxx xxxx xxxx xxxx xxxx xxxx"}' ); ?></pre>
			<?php esc_html_e( 'Instead of a file, the environment variables SPLECHEH_URL, SPLECHEH_USERNAME and SPLECHEH_APP_PASSWORD work too. Keep the password out of git and out of shared settings files.', 'splecheh' ); ?>
		</li>
		<li>
			<?php esc_html_e( 'Register the server with the AI client. For Claude Code:', 'splecheh' ); ?>
			<pre style="<?php echo esc_attr( $splecheh_pre ); ?>">claude mcp add splecheh -e SPLECHEH_CONFIG=<?php echo esc_html( $splecheh_cfg ); ?> -- node ~/splecheh-mcp/server.js</pre>
			<?php esc_html_e( 'Other MCP clients take the same command and environment variable in their own config (command "node", argument the path to server.js). For several sites, register one server per site, each with its own config file and name (e.g. splecheh-live and splecheh-local).', 'splecheh' ); ?>
		</li>
		<li>
			<?php esc_html_e( 'Check it: ask the agent for the Splecheh status. It should answer with this site\'s settings and issue totals. "HTTP 401" means the username or password is wrong; "HTTP 403" means the user\'s role is not allowed to do that.', 'splecheh' ); ?>
		</li>
		<li>
			<?php esc_html_e( 'After updating the plugin, download the server again (unzip over the old folder), run npm install, and restart it in the AI client (Claude Code: /mcp, then reconnect) so the agent sees the new tools.', 'splecheh' ); ?>
		</li>
	</ol>

	<h3 id="mcp-tools"><?php esc_html_e( 'Tools', 'splecheh' ); ?></h3>

	<ul style="list-style:disc;padding-left:1.5em;">
		<li><?php esc_html_e( 'splecheh_status — settings, issue totals and the background tasks.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'list_posts — posts by check state (with issues, clean, checked, unchecked), most issues first.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'get_post — a post\'s issues for both checks, each with the index the other tools take.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'run_check — runs Spell Check, or Interpunction Check with the configured LLM, on a post now. The report is replaced and the indexes change: read the post again before fixing.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'fix_issues — the Fix and "Fix everywhere" buttons; without a replacement the suggestion is used. Changes the post.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'ignore_issues — "Ignore in post", or "Ignore always" for the post\'s language.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'mark_complete — the "Mark complete" button.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'get_list, add_to_list, remove_from_list — the Ignore list (words and phrases) and the Auto-Apply list.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'run_background_batch — "Run now" of a background task (administrators only).', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'get_next_interpunction_task, submit_interpunction_task — see below.', 'splecheh' ); ?></li>
	</ul>

	<h3 id="mcp-agent-interpunction"><?php esc_html_e( 'Letting an Agent Do the Interpunction Check', 'splecheh' ); ?></h3>

	<p>
		<?php esc_html_e( 'Instead of the site calling the LLM configured above, the agent can do the Interpunction Check itself, post by post. Interpunction Check must be enabled; the Type setting does not matter for this.', 'splecheh' ); ?>
	</p>
	<ol style="padding-left:1.5em;">
		<li><?php esc_html_e( 'get_next_interpunction_task hands out the next post from the queue the background task uses (never checked or outdated, and with a clean Spell Check when "Require Spell Check First" is on), oldest first — or a post the agent names. It comes as numbered sentences, with the instructions and a token.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'The post is reserved for that agent for 30 minutes, so several agents working at once never get the same post.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'With submit_interpunction_task the agent sends back only the sentences that need a fix: the index, the whole corrected sentence and a short explanation. An empty list means the post is fine.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'Splecheh saves that as the post\'s report, as a run with the configured LLM would; the report names "agent" as the provider and the model the agent gives. The post itself is not changed: the issues appear on the Interpunction Details page for review, or the agent applies them with fix_issues if you ask it to.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'If the post was edited after the task was handed out, the answer is refused ("get the task again"), so a fix is never matched to the wrong sentence.', 'splecheh' ); ?></li>
	</ol>
	<p>
		<?php esc_html_e( 'A typical request to the agent: "Take the next 10 interpunction tasks from Splecheh, check them and submit the results."', 'splecheh' ); ?>
	</p>

	<h3 id="mcp-rest-routes"><?php esc_html_e( 'REST Routes', 'splecheh' ); ?></h3>

	<p>
		<?php esc_html_e( 'For scripts that use the API directly, with Basic authentication (username and Application Password). {check} is spellcheck or interpunction; issues are addressed by their index from GET /posts/{id}.', 'splecheh' ); ?>
	</p>
	<pre style="<?php echo esc_attr( $splecheh_pre ); ?>">GET  /status
GET  /posts?check=&amp;status=issues|clean|checked|unchecked|any&amp;search=&amp;post_type=&amp;per_page=&amp;page=
GET  /posts/{id}
POST /posts/{id}/{check}/run
POST /posts/{id}/{check}/fix          {"items": [{"index": 0, "replacement": "…"}], "everywhere": false}
                                      interpunction: {"items": [{"index": 0, "fixed": "…"}]}
POST /posts/{id}/{check}/ignore       {"indices": [0, 2], "scope": "post|language"}
POST /posts/{id}/{check}/complete
GET  /lists/{ignore|auto-apply}?language=
POST /lists/{list}/add                {"language": "lv", "word": "…", "replacement": "…"}
POST /lists/{list}/remove             {"language": "lv", "word": "…"}
POST /background/{check}/run
GET  /interpunction/next?post_id=
POST /posts/{id}/interpunction/submit {"token": "…", "changes": [{"index": 1, "fixed": "…", "explanation": "…"}], "model": "…"}</pre>
	<pre style="<?php echo esc_attr( $splecheh_pre ); ?>">curl -u 'splecheh-bot:xxxx xxxx xxxx xxxx xxxx xxxx' <?php echo esc_html( $splecheh_rest ); ?>/status</pre>

	<h2 id="setting-up-a-real-cron-job"><?php esc_html_e( 'Setting Up a Real Cron Job', 'splecheh' ); ?></h2>

	<p>
		<?php esc_html_e( 'By default, WordPress uses a pseudo-cron ("WP-Cron") that only fires when someone visits your site. This means scheduled tasks are unreliable on low-traffic sites. A real system cron job is faster and guaranteed to run on time.', 'splecheh' ); ?>
	</p>

	<h3 id="step-1-disable-wp-cron"><?php esc_html_e( 'Step 1 — Disable WP-Cron', 'splecheh' ); ?></h3>

	<p><?php esc_html_e( 'Add this line to your wp-config.php (before the "That\'s all, stop editing!" comment):', 'splecheh' ); ?></p>

	<pre style="background:#1e1e1e;color:#d4d4d4;padding:1em;border-radius:4px;font-size:13px;overflow:auto;">define( 'DISABLE_WP_CRON', true );</pre>

	<h3 id="step-2-add-a-system-cron-entry"><?php esc_html_e( 'Step 2 — Add a System Cron Entry', 'splecheh' ); ?></h3>

	<p><?php esc_html_e( 'Run crontab -e on your server and add one of the following entries. Replace the URL or path with your own site.', 'splecheh' ); ?></p>

	<p><strong><?php esc_html_e( 'Option A — wget (HTTP request):', 'splecheh' ); ?></strong></p>
	<pre style="background:#1e1e1e;color:#d4d4d4;padding:1em;border-radius:4px;font-size:13px;overflow:auto;">*/5 * * * * wget -q -O - https://example.com/wp-cron.php?doing_wp_cron &>/dev/null</pre>

	<p><strong><?php esc_html_e( 'Option B — WP-CLI (recommended when available):', 'splecheh' ); ?></strong></p>
	<pre style="background:#1e1e1e;color:#d4d4d4;padding:1em;border-radius:4px;font-size:13px;overflow:auto;">*/5 * * * * cd /path/to/wordpress && wp cron event run --due-now --quiet</pre>

	<p>
		<?php esc_html_e( 'Both examples run every 5 minutes. Adjust the interval to match your needs.', 'splecheh' ); ?>
	</p>

	<h3 id="why-real-cron"><?php esc_html_e( 'Why Real Cron?', 'splecheh' ); ?></h3>

	<ul style="list-style:disc;padding-left:1.5em;">
		<li><?php esc_html_e( 'Reliability — tasks run even when no one is visiting the site.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'Performance — WP-Cron adds overhead to every page request; a system cron does not.', 'splecheh' ); ?></li>
		<li><?php esc_html_e( 'Accuracy — tasks fire at the scheduled time, not whenever the next visitor happens to arrive.', 'splecheh' ); ?></li>
	</ul>
</div>
