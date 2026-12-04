#!/usr/bin/env node
// MCP server for Splecheh. It talks to a WordPress site through the plugin's
// REST routes (/wp-json/splecheh/v1/*), so every tool runs the same code as
// the buttons in the admin. Configure with either
//   SPLECHEH_CONFIG=/path/to/site.json   ({"url", "username", "password"})
// or SPLECHEH_URL, SPLECHEH_USERNAME and SPLECHEH_APP_PASSWORD
// (an Application Password of a user who can edit the posts).
import { readFileSync } from 'node:fs';
import { homedir } from 'node:os';
import { McpServer } from '@modelcontextprotocol/sdk/server/mcp.js';
import { StdioServerTransport } from '@modelcontextprotocol/sdk/server/stdio.js';
import { z } from 'zod';

function loadConfig() {
  let cfg = {};
  // A config path written in a client's JSON settings reaches us with ~ unexpanded.
  const file = (process.env.SPLECHEH_CONFIG || '').replace(/^~(?=\/|$)/, homedir());
  if (file) cfg = JSON.parse(readFileSync(file, 'utf8'));
  const url = process.env.SPLECHEH_URL || cfg.url;
  const username = process.env.SPLECHEH_USERNAME || cfg.username;
  const password = process.env.SPLECHEH_APP_PASSWORD || cfg.password;
  if (!url || !username || !password) {
    throw new Error('Set SPLECHEH_CONFIG, or SPLECHEH_URL + SPLECHEH_USERNAME + SPLECHEH_APP_PASSWORD.');
  }
  return { base: url.replace(/\/+$/, '') + '/wp-json/splecheh/v1', auth: 'Basic ' + Buffer.from(`${username}:${password}`).toString('base64') };
}

const cfg = loadConfig();

async function call(method, path, { query, body } = {}) {
  const url = new URL(cfg.base + path);
  for (const [k, v] of Object.entries(query || {})) {
    if (v !== undefined && v !== null && v !== '') url.searchParams.set(k, String(v));
  }
  let res;
  try {
    res = await fetch(url, {
      method,
      headers: { Authorization: cfg.auth, Accept: 'application/json', ...(body ? { 'Content-Type': 'application/json' } : {}) },
      body: body ? JSON.stringify(body) : undefined,
      // An interpunction run asks an LLM about every sentence: minutes, not seconds.
      signal: AbortSignal.timeout(Number(process.env.SPLECHEH_TIMEOUT_MS || 600000)),
    });
  } catch (e) {
    return { content: [{ type: 'text', text: `Request failed: ${e.message}` }], isError: true };
  }
  const text = await res.text();
  let data;
  try { data = JSON.parse(text); } catch { data = text; }
  if (!res.ok) {
    const msg = data && data.message ? data.message : String(text).slice(0, 500);
    const extra = data && data.data ? { ...data.data } : {};
    delete extra.status;
    const more = Object.keys(extra).length ? ` ${JSON.stringify(extra)}` : '';
    return { content: [{ type: 'text', text: `HTTP ${res.status}: ${msg}${more}` }], isError: true };
  }
  return { content: [{ type: 'text', text: JSON.stringify(data, null, 2) }] };
}

const server = new McpServer({ name: 'splecheh', version: '0.1.0' });

const postId = z.number().int().positive().describe('WordPress post ID');
const check = z.enum(['spellcheck', 'interpunction']).describe('spellcheck: misspelled words (aspell/pspell). interpunction: punctuation and capitalisation, checked by an LLM');
const indices = z.array(z.number().int().min(0)).min(1).describe('Issue indexes, as listed by get_post');
const list = z.enum(['ignore', 'auto-apply']).describe('ignore: words and phrases not flagged (a word: never in that language; a phrase like "Steam Deck": its words where the whole phrase is in the sentence); auto-apply: word → replacement fixed on every check');
const language = z.string().regex(/^[A-Za-z]{2,3}([_-][A-Za-z0-9]{2,8})*$/).describe('Language code, e.g. "lv", "en", "ru"');
const ro = { readOnlyHint: true };

server.registerTool('splecheh_status', {
  description: 'Splecheh settings and totals: checked post types, which checks are on, unresolved issue counts, and the background tasks (enabled, last run, posts pending).',
  annotations: ro,
}, () => call('GET', '/status'));

server.registerTool('list_posts', {
  description: 'Published posts with their spell check and interpunction state (checked_at, issue_count, outdated). "status" filters by the check named in "check"; "issues" lists the posts with the most unresolved issues first.',
  inputSchema: {
    check: check.default('spellcheck'),
    status: z.enum(['issues', 'clean', 'checked', 'unchecked', 'any']).default('issues'),
    search: z.string().optional().describe('Words in the title or content'),
    post_type: z.string().optional(),
    per_page: z.number().int().min(1).max(200).default(20),
    page: z.number().int().min(1).default(1),
  },
  annotations: ro,
}, (a) => call('GET', '/posts', { query: a }));

server.registerTool('get_post', {
  description: 'One post: its state and every issue of both checks from the saved reports, each with the index that fix_issues and ignore_issues take. Spell check issues carry the word, suggestions and the sentence it is in; interpunction issues the original and suggested sentence. issues is null when the check has not run.',
  inputSchema: { post_id: postId },
  annotations: ro,
}, ({ post_id }) => call('GET', `/posts/${post_id}`));

server.registerTool('run_check', {
  description: 'Runs a check on the post now (the "Re-run" button) and returns the new issues. It replaces the saved report, so the issue indexes change. Interpunction calls the configured LLM (can take minutes) and, by default, needs a clean, up-to-date spell check first.',
  inputSchema: { post_id: postId, check },
  annotations: { readOnlyHint: false, destructiveHint: false, idempotentHint: true, openWorldHint: true },
}, ({ post_id, check }) => call('POST', `/posts/${post_id}/${check}/run`));

server.registerTool('fix_issues', {
  description: 'EDITS THE POST: writes fixes into its content and marks those issues resolved. Spell check items take "replacement" (default: the first suggestion); interpunction items take "fixed" (default: the suggested sentence). everywhere=true (spell check only) replaces every occurrence in the post and adds word → replacement to the language\'s auto-apply list, so later checks of every post fix it too. Returns indexes that could not be applied (text changed since the check).',
  inputSchema: {
    post_id: postId,
    check,
    items: z.array(z.object({
      index: z.number().int().min(0),
      replacement: z.string().optional().describe('Spell check: the word to write'),
      fixed: z.string().optional().describe('Interpunction: the whole sentence to write'),
    })).min(1),
    everywhere: z.boolean().default(false),
  },
  annotations: { readOnlyHint: false, destructiveHint: true },
}, ({ post_id, check, items, everywhere }) => call('POST', `/posts/${post_id}/${check}/fix`, { body: { items, everywhere } }));

server.registerTool('ignore_issues', {
  description: 'Marks issues as not errors. scope "post" (default) ignores them in this post only; scope "language" (spell check only) adds the words to the global ignore list of the post\'s language. Does not change the post content.',
  inputSchema: { post_id: postId, check, indices, scope: z.enum(['post', 'language']).default('post') },
  annotations: { readOnlyHint: false, destructiveHint: false, idempotentHint: true },
}, ({ post_id, check, indices, scope }) => call('POST', `/posts/${post_id}/${check}/ignore`, { body: { indices, scope } }));

server.registerTool('mark_complete', {
  description: 'Resolves every issue still open in the post\'s report ("Mark complete"), for a post reviewed by hand whose remaining flags are fine.',
  inputSchema: { post_id: postId, check },
  annotations: { readOnlyHint: false, destructiveHint: false, idempotentHint: true },
}, ({ post_id, check }) => call('POST', `/posts/${post_id}/${check}/complete`));

server.registerTool('get_list', {
  description: 'Reads the ignore list or the auto-apply list, per language.',
  inputSchema: { list, language: language.optional() },
  annotations: ro,
}, ({ list, language }) => call('GET', `/lists/${list}`, { query: { language } }));

server.registerTool('add_to_list', {
  description: 'Adds to a list: a word or phrase (ignore), or word + replacement (auto-apply). Applies to every post of that language from its next check.',
  inputSchema: {
    list,
    language,
    word: z.string().describe('ignore: a word, or a multi-word name such as "Steam Deck"; auto-apply: the misspelled word'),
    replacement: z.string().optional().describe('auto-apply only'),
  },
  annotations: { readOnlyHint: false, destructiveHint: false, idempotentHint: true },
}, (a) => call('POST', `/lists/${a.list}/add`, { body: a }));

server.registerTool('remove_from_list', {
  description: 'Removes a word or phrase from a list.',
  inputSchema: { list, language, word: z.string() },
  annotations: { readOnlyHint: false, destructiveHint: true, idempotentHint: true },
}, (a) => call('POST', `/lists/${a.list}/remove`, { body: a }));

server.registerTool('run_background_batch', {
  description: 'Runs one batch of the background task now ("Run now": the next posts that are unchecked or outdated) and returns its summary. Needs an administrator.',
  inputSchema: { check },
  annotations: { readOnlyHint: false, destructiveHint: false, openWorldHint: true },
}, ({ check }) => call('POST', `/background/${check}/run`));

server.registerTool('get_next_interpunction_task', {
  description: 'Gets the next post waiting for an interpunction check, for YOU to check instead of the site\'s configured LLM: its numbered sentences, the instructions and a token. The post is reserved for you for 30 minutes. Check every sentence, then call submit_interpunction_task. post_id picks a specific post instead. post_id null in the answer means the queue is empty.',
  inputSchema: { post_id: postId.optional() },
  annotations: { readOnlyHint: false, destructiveHint: false },
}, ({ post_id }) => call('GET', '/interpunction/next', { query: { post_id } }));

server.registerTool('submit_interpunction_task', {
  description: 'Sends your interpunction check of a post from get_next_interpunction_task: only the sentences that need a fix (index + the whole corrected sentence + a short explanation); an empty list means all are correct. Saves the post\'s report; it does NOT change the post — the fixes wait for review (Interpunction Details page, or fix_issues). Refused if the post changed since the task: get it again.',
  inputSchema: {
    post_id: postId,
    token: z.string().describe('The token from get_next_interpunction_task, unchanged'),
    changes: z.array(z.object({
      index: z.number().int().min(0),
      fixed: z.string().describe('The whole corrected sentence'),
      explanation: z.string().default(''),
    })),
    model: z.string().optional().describe('Who checked, e.g. your model name; kept in the report'),
  },
  annotations: { readOnlyHint: false, destructiveHint: false },
}, ({ post_id, ...body }) => call('POST', `/posts/${post_id}/interpunction/submit`, { body }));

await server.connect(new StdioServerTransport());
