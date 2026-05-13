# Rename: WA Bot → walini

Rebranding project from "WA Bot" to **walini** (all lowercase) across the dashboard UI, banners, scripts, and documentation. No functional changes were made during this process.

## Modified Files

**Dashboard PHP (Frontend):**

* `web/login.php` — `<title>` + `<h1>` heading.
* `web/index.php` — `<title>`.
* `web/settings.php` — `<title>` + fallback default input for `bot_name`.
* `web/keywords.php` — `<title>`.
* `web/menus.php` — `<title>` + hardcoded `$botName` in the WhatsApp preview.
* `web/ai.php` — `<title>`.
* `web/logs.php` — `<title>`.
* `web/placeholders.php` — `<title>` + example values for the `{bot_name}` placeholder in the reference table.
* `web/debug.php` — Diagnostic header + folder path hint message.
* `web/partials/sidebar.php` — Logo text.
* `web/assets/css/style.css` — Header comments.

**Backend Node.js:**

* `bot/index.js` — Startup console log, `bot_name` fallback in the placeholder resolver, and the **Baileys `browser` identity** (shown in WhatsApp → Linked Devices). ⚠️ Changing the `browser` identity *may* trigger a QR re-scan on the first startup.
* `bot/database.js` — Fallback string in `getRootMenuText()` if the `bot_name` setting is not yet set.

**Database:**

* `database/schema.sql` — Seed value for `bot_name` = `'walini'` (applies only to fresh installs; existing DBs are unaffected due to `INSERT OR IGNORE`).

**Scripts & Documentation:**

* `start.sh` — Header comments + ASCII banner.
* `package.json` — `name` and `description`.
* `README.md` — Main title + folder name in the project structure tree.

## Files NOT Changed (Intentional)

* **PHP Session Name** (`wa_dashboard` in `login.php`/`logout.php`) — Changing this would force logout for all active users. Can be updated manually later if needed.
* **Physical Folder Name** on disk (`wa-chatbot/`) — This edit script only modifies text within files, not OS folder names. Use `mv` manually if needed.
* **Existing Database** — The `bot_name` setting in an existing `chatbot.db` will still be `'WA Bot'`. Update it via Dashboard → Settings → Bot Name, or leave it (the code uses `'walini'` as a fallback).
* `bot/api.js`, `web/config.php`, `web/logout.php`, `web/placeholders.php`, `web/api/proxy.php`, `web/assets/js/app.js`, `bot/cleanup-db.js` — No branding strings found.

---

# Baileys Feature Restoration — Changelog

Restored functionality lost during the migration from `whatsapp-web.js` to Baileys, **without rolling back**, while maintaining the media-saving `#update` feature built on top of Baileys.

## Test Status

* `test.js` — 49 passed, 0 failed (helpers + DB).
* `test-api.js` — 24 passed, 0 failed (REST endpoints + system-row protection).
* `test-routing.js` — 14 passed, 0 failed (message handler priority).
* **Total: 87 tests passed.**

## Message Handler Priority (As confirmed)

```text
1. Location message      → Save session + reply location_reply → STOP
2. Caption '#update'     → save_media + reply success/failure  → STOP
3. AI prefix (bot:, ai:) → Call AI → Send reply                → STOP
4. Normal flow           → Menu → Keyword → Digit → AI Fallback → Static Fallback

```

**Pre-routing filters (all silently skipped):**

* `msg.key.fromMe` = true
* `msg.key.remoteJid === 'status@broadcast'`
* `msg.key.remoteJid` ends with `@g.us` (Groups)
* `bot_active !== '1'`

---

## Modified Files

### `bot/index.js` (412 line changes)

**RESTORED Features:**

* `extractLocation(msg)` — Handles ephemeral/viewOnce wrappers, fallback from `name` to `address`.
* **Location handler in message loop** — Saves to session and triggers automatic reply.
* `resolvePlaceholders(text, msg)` — Supports 19 placeholders:
* **Sync:** `{nomor} {nama} {pesan} {platform} {jam} {tanggal} {hari} {bot_nama} {bot_nomor} {bot_name} {lokasi_lat} {lokasi_lng} {lokasi_nama} {lokasi_url} {lokasi_terakhir_lat} {lokasi_terakhir_lng} {lokasi_terakhir_url}`
* **Async:** (only fetched if present in text): `{foto}` `{status}`


* **AI prefix matching** via `ai.matchPrefix()` → `resolveAiReply()`.
* **AI fallback** via `ai.getFallbackAi()` in `resolveReply()`.
* `sendResult()` — Resolves placeholders for ALL replies (text, image captions, menus, and AI).

**MAINTAINED Features (from Baileys version):**

* `tryHandleMediaSave()` — `#update` media-save (placeholders are also resolved here).
* `getMediaInfo()`, `extFromMime()`, `toBytes()` — Baileys-specific media handling.
* **Filename format:** `uploads/received/{phone}_{YYYYMMDD_HHMMSS}_{rand4}.{ext}`.
* Voice note (PTT) skip and 20MB hard cap.

**Baileys API Mapping Used:**

| whatsapp-web.js | Baileys Equivalent Used |
| --- | --- |
| `msg.type === 'location'` | `msg.message?.locationMessage` (+ ephemeral unwrap) |
| `msg.location.latitude` | `degreesLatitude` |
| `msg.location.description` | `name` → fallback to `address` |
| `msg.notifyName` | `msg.pushName` |
| `msg.deviceType` | Not used (`{platform}` returns empty string) |
| `client.info.pushname` | `sock.user?.name` |
| `client.info.wid.user` | `sock.user?.id.split('@')[0].split(':')[0]` |
| `getProfilePicUrl(jid)` | `sock.profilePictureUrl(jid, 'image')` |
| `getContactById(jid).getAbout()` | `sock.fetchStatus(jid)` (handles `{status}` and `[{status}]`) |
| `msg.reply(text)` | `sock.sendMessage(jid, { text }, { quoted: msg })` |

> [!IMPORTANT]
> **Empty Placeholder Note:** As per instructions, if a placeholder has no value (e.g., `{lokasi_lat}` when no location exists), the literal token is **REMOVED** rather than left as text.

---

### `bot/database.js` (74 line changes)

**ADDED to your file:**

* 4 new migrations for `keywords` columns:
* `action TEXT DEFAULT NULL`
* `failure_reply TEXT DEFAULT NULL`
* `allowed_media_types TEXT DEFAULT NULL`
* `is_system INTEGER NOT NULL DEFAULT 0`


* `seedSystemKeywords()` — Runs on every `initDb()`, idempotent (keyed by `action='save_media' AND is_system=1`).
* `getKeywordById(id)` — Used by `api.js`.
* **System-row protection in `updateKeyword()**` — `keyword` & `action` are merged from the existing row if `is_system=1`.
* **System-row protection in `deleteKeyword()**` — Throws error if `is_system=1`.
* `_keywordParams()` — Added 3 new fields; `is_system` is **intentionally excluded** (only the seeder can set this).

---

### `bot/api.js` (58 line changes)

**ADDED:**

* `normalizeKeyword()` — Extracts 3 new fields from request body.
* `mergeForSystemUpdate(existing, body)` — For PUT, forces `keyword` + `action` from the DB row.
* `POST /api/keywords` — Rejects if `action === 'save_media'` (400).
* `POST /api/keywords` — Silently strips `is_system` from body.
* `PUT /api/keywords/:id` — 404 if missing; uses `mergeForSystemUpdate` for system rows.
* `DELETE /api/keywords/:id` — 403 if `is_system=1`.

---

### `web/keywords.php` (145 line changes)

**ADDED:**

* CSS for system badges (🔒 `kw-system-badge`) and action badges (💾 `kw-action-badge`).
* CSS for `.media-type-checks`, `.check-inline`, and `.input-readonly`.
* Badge rendering in the Keyword column.
* Hidden fields for `kw-is-system` and `kw-action`.
* Delete button hidden for system rows.
* **`<div id="save-media-config">` block** including:
* `kw-failure-reply` textarea + 500-character counter.
* 4 media type checkboxes (image/video/audio/document).


* `openModal()` extensions: Read-only keyword/match_type for system rows; hide reply tabs; show save-media config if applicable.
* `saveKeyword()` extensions: Appends new fields to payload; validates minimum 1 media type selection.

---

### `database/schema.sql` (Full File)

Complete schema for fresh installs, including:

* Updated `keywords` columns (4 new fields).
* Updated `sessions` columns (4 location fields).
* Sample keywords, menus, and settings intact.

> [!TIP]
> For **fresh installs**, use this schema. For **existing DBs**, `database.js` contains `migrations[]` to automatically add missing columns.

---

## Usage Instructions

1. **Fresh Install:** Copy the 5 files from the ZIP to your project structure. Run `node bot/index.js`. The database will be created from the schema.
2. **Update Existing:** Backup `database/chatbot.db`. Copy the 4 core files (`bot/index.js`, `bot/database.js`, `bot/api.js`, `web/keywords.php`) to the project. Restart the bot. Migrations will handle the DB updates, and `seedSystemKeywords()` will insert the `#update` row automatically.