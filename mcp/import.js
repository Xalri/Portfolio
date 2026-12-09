#!/usr/bin/env node
// Import existing file-based posts into the SQLite database.
// Usage: DB_PATH=./blog.db node import.js /path/to/Portfolio/content/posts

import Database from "better-sqlite3";
import fs from "fs";
import path from "path";
import YAML from "yaml";

const postsDir = process.argv[2];
if (!postsDir) { console.error("Usage: node import.js <content/posts dir>"); process.exit(1); }

const DB_PATH = process.env.DB_PATH || "/data/blog.db";
const db = new Database(DB_PATH);

db.exec(`
  CREATE TABLE IF NOT EXISTS posts (
    slug        TEXT PRIMARY KEY CHECK(slug GLOB '[a-z0-9-]*'),
    title_en    TEXT NOT NULL,
    title_fr    TEXT NOT NULL,
    summary_en  TEXT NOT NULL DEFAULT '',
    summary_fr  TEXT NOT NULL DEFAULT '',
    body_en     TEXT NOT NULL DEFAULT '',
    body_fr     TEXT NOT NULL DEFAULT '',
    date        TEXT NOT NULL CHECK(date GLOB '[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9]'),
    tags        TEXT NOT NULL DEFAULT '[]',
    draft       INTEGER NOT NULL DEFAULT 0,
    cover       TEXT,
    created_at  TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at  TEXT NOT NULL DEFAULT (datetime('now'))
  )
`);

const insert = db.prepare(`INSERT OR REPLACE INTO posts
  (slug, title_en, title_fr, summary_en, summary_fr, body_en, body_fr, date, tags, draft, cover)
  VALUES (@slug, @title_en, @title_fr, @summary_en, @summary_fr, @body_en, @body_fr, @date, @tags, @draft, @cover)`);

const dirs = fs.readdirSync(postsDir, { withFileTypes: true })
  .filter(d => d.isDirectory() && !d.name.startsWith("_"));

const importAll = db.transaction(() => {
  for (const d of dirs) {
    const slug = d.name;
    const dir = path.join(postsDir, slug);
    const yamlPath = path.join(dir, "post.yaml");
    if (!fs.existsSync(yamlPath)) continue;

    const meta = YAML.parse(fs.readFileSync(yamlPath, "utf-8"));
    const title = typeof meta.title === "string"
      ? { en: meta.title, fr: meta.title }
      : meta.title;
    const summary = typeof meta.summary === "string"
      ? { en: meta.summary, fr: meta.summary }
      : (meta.summary || { en: "", fr: "" });

    // YAML parses unquoted dates as timestamps
    let date = meta.date;
    if (typeof date === "number") {
      date = new Date(date * 1000).toISOString().slice(0, 10);
    } else {
      date = String(date).slice(0, 10);
    }

    const bodyEn = fs.existsSync(path.join(dir, "en.md")) ? fs.readFileSync(path.join(dir, "en.md"), "utf-8") : "";
    const bodyFr = fs.existsSync(path.join(dir, "fr.md")) ? fs.readFileSync(path.join(dir, "fr.md"), "utf-8") : "";

    insert.run({
      slug,
      title_en: title.en || title.fr || slug,
      title_fr: title.fr || title.en || slug,
      summary_en: summary.en || "",
      summary_fr: summary.fr || "",
      body_en: bodyEn,
      body_fr: bodyFr,
      date,
      tags: JSON.stringify(meta.tags || []),
      draft: meta.draft ? 1 : 0,
      cover: meta.cover || null,
    });
    console.log(`  imported: ${slug}`);
  }
});

importAll();
console.log(`Done — ${dirs.length} posts imported into ${DB_PATH}`);
