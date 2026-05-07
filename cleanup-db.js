// Run this ONCE on server to fix duplicate keywords: node cleanup-db.js
const initSqlJs = require('sql.js');
const fs = require('fs');
const path = require('path');

const DB_PATH = path.join(__dirname, 'database/chatbot.db');

async function cleanup() {
    const SQL = await initSqlJs();

    if (!fs.existsSync(DB_PATH)) {
        console.log('❌ Database not found at', DB_PATH);
        process.exit(1);
    }

    const db = new SQL.Database(fs.readFileSync(DB_PATH));

    // Show current state
    const before = db.exec('SELECT id, keyword, hit_count FROM keywords ORDER BY id')[0];
    console.log('\n📋 Keywords BEFORE cleanup:');
    if (before) {
        before.values.forEach(row => console.log(`  id=${row[0]} keyword="${row[1]}" hits=${row[2]}`));
    }

    // Keep only one copy of each keyword (the one with highest hit_count, lowest id as tiebreak)
    db.run(`
        DELETE FROM keywords
        WHERE id NOT IN (
            SELECT MIN(id) FROM keywords
            GROUP BY keyword, match_type
        )
        AND hit_count = 0
    `);

    // For keywords with hits, keep the one with most hits
    db.run(`
        DELETE FROM keywords
        WHERE id NOT IN (
            SELECT id FROM (
                SELECT id, ROW_NUMBER() OVER (PARTITION BY keyword ORDER BY hit_count DESC, id ASC) as rn
                FROM keywords
            ) WHERE rn = 1
        )
    `);

    const after = db.exec('SELECT id, keyword, hit_count FROM keywords ORDER BY id')[0];
    console.log('\n✅ Keywords AFTER cleanup:');
    if (after) {
        after.values.forEach(row => console.log(`  id=${row[0]} keyword="${row[1]}" hits=${row[2]}`));
    }

    // Save
    const data = db.export();
    fs.writeFileSync(DB_PATH, Buffer.from(data));
    console.log('\n💾 Database saved. Cleanup complete!');
    console.log('👉 Now restart the bot: npm start');
}

cleanup().catch(e => { console.error('Error:', e); process.exit(1); });
