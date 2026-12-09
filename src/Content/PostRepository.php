<?php

declare(strict_types=1);

namespace Portfolio\Content;

use DateTimeImmutable;
use PDO;

/**
 * Blog posts stored in a SQLite database (read-only from here; the MCP server writes).
 * Drafts and posts dated in the future are hidden, unless $showUnpublished.
 */
final class PostRepository
{
    /** @var array<string, Post>|null By slug */
    private ?array $posts = null;

    private PDO $db;

    public function __construct(
        string $dbPath,
        private readonly DateTimeImmutable $today,
        private readonly bool $showUnpublished = false,
    ) {
        $this->db = new PDO("sqlite:$dbPath", options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->db->exec('PRAGMA journal_mode = WAL');
    }

    /** @return list<Post> */
    public function all(): array
    {
        return array_values($this->load());
    }

    /** @return list<Post> The posts with the tag */
    public function tagged(string $tag): array
    {
        return array_values(array_filter($this->load(), static fn (Post $post): bool => in_array($tag, $post->tags, true)));
    }

    /** @return list<string> Every tag, the most used first */
    public function tags(): array
    {
        $counts = [];
        foreach ($this->load() as $post) {
            foreach ($post->tags as $tag) {
                $counts[$tag] = ($counts[$tag] ?? 0) + 1;
            }
        }
        arsort($counts);

        return array_map('strval', array_keys($counts));
    }

    public function find(string $slug): ?Post
    {
        return $this->load()[$slug] ?? null;
    }

    /** @return array{previous: ?Post, next: ?Post} The older and the newer post */
    public function neighbours(Post $post): array
    {
        $posts = $this->all();
        $i = array_search($post, $posts, true);

        return [
            'previous' => $posts[$i + 1] ?? null,
            'next' => $i > 0 ? $posts[$i - 1] : null,
        ];
    }

    /** @return array<string, Post> */
    private function load(): array
    {
        if ($this->posts !== null) {
            return $this->posts;
        }

        $posts = [];
        foreach ($this->db->query('SELECT * FROM posts ORDER BY date DESC, slug DESC') as $row) {
            $post = Post::fromArray($row['slug'], [
                'title' => ['en' => $row['title_en'], 'fr' => $row['title_fr']],
                'summary' => ['en' => $row['summary_en'], 'fr' => $row['summary_fr']],
                'date' => $row['date'],
                'tags' => json_decode($row['tags'], true) ?: [],
                'draft' => (bool) $row['draft'],
                'cover' => $row['cover'],
            ], array_filter([
                'en' => $row['body_en'] !== '' ? $row['body_en'] : null,
                'fr' => $row['body_fr'] !== '' ? $row['body_fr'] : null,
            ]));

            if ($this->showUnpublished || $post->isPublishedOn($this->today)) {
                $posts[$post->slug] = $post;
            }
        }

        return $this->posts = $posts;
    }
}
