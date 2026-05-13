// bot/ai.js — AI Chat handler
// Config lives in database/ai.json — edit that file to set your key, URL, model, and prefixes.

'use strict';

const https  = require('https');
const http   = require('http');
const fs     = require('fs');
const path   = require('path');

// bot/ai.js lives in bot/, database/ai.json is one level up then into database/
const CONF_PATH = path.join(__dirname, '../database/ai.json');

// ─── Config helpers ────────────────────────────────────────────

function readConf() {
    if (!fs.existsSync(CONF_PATH)) {
        throw new Error('AI not configured — create database/ai.json');
    }
    const raw  = fs.readFileSync(CONF_PATH, 'utf8');
    const data = JSON.parse(raw);
    if (!data || typeof data !== 'object') {
        throw new Error('database/ai.json is malformed');
    }
    return data;
}

function writeConf(data) {
    fs.mkdirSync(path.dirname(CONF_PATH), { recursive: true });
    fs.writeFileSync(CONF_PATH, JSON.stringify(data, null, 4), 'utf8');
}

// ─── Internal HTTP helper ──────────────────────────────────────

function httpPost(url, payload, headers) {
    return new Promise((resolve, reject) => {
        const body   = JSON.stringify(payload);
        const parsed = new URL(url);
        const lib    = parsed.protocol === 'https:' ? https : http;

        const options = {
            hostname: parsed.hostname,
            port:     parsed.port || (parsed.protocol === 'https:' ? 443 : 80),
            path:     parsed.pathname + parsed.search,
            method:   'POST',
            headers:  {
                'Content-Type':   'application/json',
                'Content-Length': Buffer.byteLength(body),
                ...headers,
            },
            timeout: 60_000,
        };

        const req = lib.request(options, (res) => {
            let raw = '';
            res.on('data', chunk => { raw += chunk; });
            res.on('end',  ()    => resolve({ statusCode: res.statusCode, body: raw }));
        });

        req.on('error',   reject);
        req.on('timeout', () => { req.destroy(); reject(new Error('AI request timed out')); });
        req.write(body);
        req.end();
    });
}

// ─── Public API ────────────────────────────────────────────────

/**
 * Send a message to the AI API.
 *
 * @param {string} trigger  - The matched prefix trigger, e.g. "bot:" — used to look up system_prompt.
 * @param {string} message  - The user's message (prefix already stripped).
 * @returns {Promise<string>} The AI's reply text.
 * @throws {Error} On config or network failure.
 */
async function chat(trigger, message) {
    if (!message || !message.trim()) {
        throw new Error('Message cannot be empty');
    }

    const conf  = readConf();
    const url   = conf.url   || '';
    const model = conf.model || '';
    const key   = conf.key   || '';

    if (!url || !key) {
        throw new Error('AI not configured — set url and key in database/ai.json');
    }

    // Find system_prompt for this trigger (case-insensitive)
    const prefixes     = Array.isArray(conf.prefixes) ? conf.prefixes : [];
    const prefixEntry  = prefixes.find(
        p => (p.trigger || '').toLowerCase() === (trigger || '').toLowerCase()
    );
    const systemPrompt = prefixEntry?.system_prompt || 'You are a helpful WhatsApp assistant.';

    const payload = {
        model,
        messages: [
            { role: 'system', content: systemPrompt },
            { role: 'user',   content: message.trim() },
        ],
    };

    const { statusCode, body: raw } = await httpPost(url, payload, {
        'Authorization': 'Bearer ' + key,
    });

    if (statusCode >= 400) {
        throw new Error(`AI API error (HTTP ${statusCode}): ${raw}`);
    }

    const decoded = JSON.parse(raw);
    if (!decoded || typeof decoded !== 'object') {
        throw new Error('Invalid JSON from AI API');
    }
    if (decoded.error) {
        throw new Error(`AI API returned error: ${JSON.stringify(decoded.error)}`);
    }

    const text = decoded?.choices?.[0]?.message?.content;
    if (!text) {
        throw new Error('Unexpected response shape from AI API');
    }

    return text.trim();
}

/**
 * Get safe config for the dashboard — key is NEVER included.
 * @returns {{ url: string, model: string, key_set: boolean, prefixes: Array, fallback_ai: string|null }}
 */
function get() {
    try {
        const conf = readConf();
        return {
            url:         conf.url   || '',
            model:       conf.model || '',
            key_set:     !!conf.key,
            prefixes:    Array.isArray(conf.prefixes) ? conf.prefixes : [],
            fallback_ai: conf.fallback_ai || null,
        };
    } catch {
        return { url: '', model: '', key_set: false, prefixes: [], fallback_ai: null };
    }
}

/**
 * Save url + model only — key is intentionally never overwritten from this method.
 * @param {{ url?: string, model?: string }} body
 */
function setConfig(body) {
    let conf = {};
    try { conf = readConf(); } catch { /* first time */ }
    if (body.url   !== undefined) conf.url   = String(body.url).trim();
    if (body.model !== undefined) conf.model = String(body.model).trim();
    writeConf(conf);
}

/**
 * Save the API key only — separate explicit method so it's never accidentally
 * overwritten by a general settings save from the UI.
 * @param {string} key
 */
function setKey(key) {
    let conf = {};
    try { conf = readConf(); } catch { /* first time */ }
    conf.key = String(key).trim();
    writeConf(conf);
}

/**
 * Replace the full prefixes array.
 * Each entry: { trigger: string, system_prompt: string }
 * @param {Array<{ trigger: string, system_prompt: string }>} prefixes
 */
function setPrefixes(prefixes) {
    if (!Array.isArray(prefixes)) throw new Error('prefixes must be an array');
    let conf = {};
    try { conf = readConf(); } catch { /* first time */ }
    conf.prefixes = prefixes.map(p => ({
        trigger:       String(p.trigger       || '').trim().toLowerCase(),
        system_prompt: String(p.system_prompt || '').trim(),
    }));
    writeConf(conf);
}

/**
 * Set (or clear) the fallback_ai trigger.
 * @param {string|null} trigger  e.g. "bot:" or null to disable
 */
function setFallbackAi(trigger) {
    let conf = {};
    try { conf = readConf(); } catch { /* first time */ }
    conf.fallback_ai = trigger ? String(trigger).trim().toLowerCase() : null;
    writeConf(conf);
}

/**
 * Given a raw message text, check if it starts with any configured prefix.
 * Returns { matched: true, trigger, question } or { matched: false }.
 * Case-insensitive. Works with or without space after colon.
 * @param {string} text
 * @returns {{ matched: boolean, trigger?: string, question?: string }}
 */
function matchPrefix(text) {
    let conf = {};
    try { conf = readConf(); } catch { return { matched: false }; }

    const prefixes = Array.isArray(conf.prefixes) ? conf.prefixes : [];
    const lower    = text.toLowerCase();

    for (const p of prefixes) {
        const t = (p.trigger || '').toLowerCase();
        if (!t) continue;
        if (lower.startsWith(t)) {
            const question = text.slice(t.length).trim();
            return { matched: true, trigger: t, question };
        }
    }
    return { matched: false };
}

/**
 * Return the configured fallback_ai trigger string, or null.
 * @returns {string|null}
 */
function getFallbackAi() {
    try {
        const conf = readConf();
        return conf.fallback_ai || null;
    } catch {
        return null;
    }
}

module.exports = { chat, get, setConfig, setKey, setPrefixes, setFallbackAi, matchPrefix, getFallbackAi };
