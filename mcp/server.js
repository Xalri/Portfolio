#!/usr/bin/env node

import { McpServer } from "@modelcontextprotocol/sdk/server/mcp.js";
import { StreamableHTTPServerTransport } from "@modelcontextprotocol/sdk/server/streamableHttp.js";
import { z } from "zod";
import Database from "better-sqlite3";
import http from "http";
import crypto from "crypto";

const PORT = parseInt(process.env.PORT || "3000", 10);
const TOKEN = process.env.MCP_TOKEN;
if (!TOKEN) { console.error("MCP_TOKEN is required"); process.exit(1); }

const DB_PATH = process.env.DB_PATH || "/data/blog.db";
const db = new Database(DB_PATH);
db.pragma("journal_mode = WAL");
db.pragma("foreign_keys = ON");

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

function rowToPost(row, includeBody = false) {
  const post = {
    slug: row.slug,
    title: { en: row.title_en, fr: row.title_fr },
    summary: { en: row.summary_en, fr: row.summary_fr },
    date: row.date,
    tags: JSON.parse(row.tags),
    draft: !!row.draft,
    cover: row.cover || null,
  };
  if (includeBody) post.body = { en: row.body_en, fr: row.body_fr };
  return post;
}

const stmts = {
  all: db.prepare("SELECT * FROM posts ORDER BY date DESC, slug DESC"),
  bySlug: db.prepare("SELECT * FROM posts WHERE slug = ?"),
  insert: db.prepare(`INSERT INTO posts (slug, title_en, title_fr, summary_en, summary_fr, body_en, body_fr, date, tags, draft, cover)
    VALUES (@slug, @title_en, @title_fr, @summary_en, @summary_fr, @body_en, @body_fr, @date, @tags, @draft, @cover)`),
  delete: db.prepare("DELETE FROM posts WHERE slug = ?"),
};

// --- MCP server ---
function createMcpServer() {
  const server = new McpServer({ name: "portfolio-blog", version: "1.0.0" });

  server.tool("list_posts", "List all blog posts including drafts (slug, title, date, tags, draft)", {}, () => {
    const posts = stmts.all.all().map(r => rowToPost(r, false));
    return { content: [{ type: "text", text: JSON.stringify(posts, null, 2) }] };
  });

  server.tool("get_post", "Get a blog post's full content", {
    slug: z.string().describe("Post slug")
  }, ({ slug }) => {
    const row = stmts.bySlug.get(slug);
    if (!row) return { content: [{ type: "text", text: `Post "${slug}" not found` }], isError: true };
    return { content: [{ type: "text", text: JSON.stringify(rowToPost(row, true), null, 2) }] };
  });

  server.tool("create_post", "Create a new blog post (live instantly)", {
    slug: z.string().regex(/^[a-z0-9-]+$/).describe("URL slug"),
    title_en: z.string(),
    title_fr: z.string(),
    summary_en: z.string().describe("One sentence"),
    summary_fr: z.string().describe("One sentence"),
    body_en: z.string().describe("English markdown"),
    body_fr: z.string().describe("French markdown"),
    date: z.string().regex(/^\d{4}-\d{2}-\d{2}$/).optional().describe("YYYY-MM-DD, defaults to today"),
    tags: z.array(z.string()).optional(),
    draft: z.boolean().optional(),
    cover: z.string().optional()
  }, (args) => {
    const existing = stmts.bySlug.get(args.slug);
    if (existing) return { content: [{ type: "text", text: `Slug "${args.slug}" already exists` }], isError: true };
    stmts.insert.run({
      slug: args.slug,
      title_en: args.title_en,
      title_fr: args.title_fr,
      summary_en: args.summary_en,
      summary_fr: args.summary_fr,
      body_en: args.body_en,
      body_fr: args.body_fr,
      date: args.date || new Date().toISOString().slice(0, 10),
      tags: JSON.stringify(args.tags || []),
      draft: args.draft ? 1 : 0,
      cover: args.cover || null,
    });
    return { content: [{ type: "text", text: `Created: /blog/${args.slug}` }] };
  });

  server.tool("update_post", "Update a blog post (only pass fields to change)", {
    slug: z.string(),
    title_en: z.string().optional(),
    title_fr: z.string().optional(),
    summary_en: z.string().optional(),
    summary_fr: z.string().optional(),
    body_en: z.string().optional(),
    body_fr: z.string().optional(),
    date: z.string().regex(/^\d{4}-\d{2}-\d{2}$/).optional(),
    tags: z.array(z.string()).optional(),
    draft: z.boolean().optional(),
    cover: z.string().nullable().optional()
  }, (args) => {
    const row = stmts.bySlug.get(args.slug);
    if (!row) return { content: [{ type: "text", text: `Post "${args.slug}" not found` }], isError: true };

    const sets = [];
    const params = { slug: args.slug };
    if (args.title_en !== undefined)   { sets.push("title_en = @title_en");     params.title_en = args.title_en; }
    if (args.title_fr !== undefined)   { sets.push("title_fr = @title_fr");     params.title_fr = args.title_fr; }
    if (args.summary_en !== undefined) { sets.push("summary_en = @summary_en"); params.summary_en = args.summary_en; }
    if (args.summary_fr !== undefined) { sets.push("summary_fr = @summary_fr"); params.summary_fr = args.summary_fr; }
    if (args.body_en !== undefined)    { sets.push("body_en = @body_en");       params.body_en = args.body_en; }
    if (args.body_fr !== undefined)    { sets.push("body_fr = @body_fr");       params.body_fr = args.body_fr; }
    if (args.date !== undefined)       { sets.push("date = @date");             params.date = args.date; }
    if (args.tags !== undefined)       { sets.push("tags = @tags");             params.tags = JSON.stringify(args.tags); }
    if (args.draft !== undefined)      { sets.push("draft = @draft");           params.draft = args.draft ? 1 : 0; }
    if (args.cover !== undefined)      { sets.push("cover = @cover");           params.cover = args.cover; }

    if (sets.length === 0) return { content: [{ type: "text", text: "Nothing to update" }] };
    sets.push("updated_at = datetime('now')");
    db.prepare(`UPDATE posts SET ${sets.join(", ")} WHERE slug = @slug`).run(params);
    return { content: [{ type: "text", text: `Updated: /blog/${args.slug}` }] };
  });

  server.tool("delete_post", "Delete a blog post", {
    slug: z.string()
  }, ({ slug }) => {
    const row = stmts.bySlug.get(slug);
    if (!row) return { content: [{ type: "text", text: `Post "${slug}" not found` }], isError: true };
    stmts.delete.run(slug);
    return { content: [{ type: "text", text: `Deleted: ${slug}` }] };
  });

  return server;
}

// --- HTTP server ---
const sessions = new Map();

const httpServer = http.createServer(async (req, res) => {
  if (req.method === "GET" && req.url === "/health") {
    res.writeHead(200, { "Content-Type": "text/plain" }); res.end("ok"); return;
  }

  if (!req.url?.startsWith("/mcp")) {
    res.writeHead(404); res.end("Not found"); return;
  }

  const auth = req.headers.authorization;
  if (!auth || auth !== `Bearer ${TOKEN}`) {
    res.writeHead(401); res.end("Unauthorized"); return;
  }

  if (req.method === "DELETE") {
    const sid = req.headers["mcp-session-id"];
    if (sid && sessions.has(sid)) { await sessions.get(sid).close(); sessions.delete(sid); }
    res.writeHead(200); res.end(); return;
  }

  if (req.method === "GET") {
    const sid = req.headers["mcp-session-id"];
    if (sid && sessions.has(sid)) { await sessions.get(sid).handleRequest(req, res); return; }
    res.writeHead(400); res.end("No session"); return;
  }

  if (req.method !== "POST") { res.writeHead(405); res.end(); return; }

  const sid = req.headers["mcp-session-id"];
  if (sid && sessions.has(sid)) {
    await sessions.get(sid).handleRequest(req, res);
    return;
  }

  const transport = new StreamableHTTPServerTransport({ sessionIdGenerator: () => crypto.randomUUID() });
  const server = createMcpServer();
  await server.connect(transport);
  transport.onclose = () => { if (transport.sessionId) sessions.delete(transport.sessionId); };
  await transport.handleRequest(req, res);
  if (transport.sessionId) sessions.set(transport.sessionId, transport);
});

httpServer.listen(PORT, () => console.log(`portfolio-blog MCP listening on :${PORT}/mcp`));
