<?php
/**
 * HelpService — Help Center article management.
 * Articles are filtered by role on read; NULL role = visible to all roles.
 */
class HelpService
{
    public const TYPES = ['guide', 'faq'];

    // ── Read ──────────────────────────────────────────────────────────────────

    /**
     * Return published articles for a given role, merged with global (role=NULL) articles.
     * Returns two keys: 'guide' and 'faq', each an array grouped by category.
     */
    public static function getForRole(string $role): array
    {
        $rows = DB::query(
            "SELECT * FROM help_articles
              WHERE published = 1
                AND (role IS NULL OR role = ?)
              ORDER BY sort_order ASC, id ASC",
            [$role]
        );

        return self::groupByTypeAndCategory($rows);
    }

    /**
     * Return all articles (any role, published or not) for admin management.
     */
    public static function getAll(?string $roleFilter = null, ?string $typeFilter = null): array
    {
        $where  = ['1=1'];
        $params = [];

        if ($roleFilter !== null && $roleFilter !== '') {
            if ($roleFilter === '_global') {
                $where[]  = 'role IS NULL';
            } else {
                $where[]  = 'role = ?';
                $params[] = $roleFilter;
            }
        }
        if ($typeFilter && in_array($typeFilter, self::TYPES, true)) {
            $where[]  = 'type = ?';
            $params[] = $typeFilter;
        }

        return DB::query(
            'SELECT * FROM help_articles WHERE ' . implode(' AND ', $where) .
            ' ORDER BY role ASC, sort_order ASC, id ASC',
            $params
        );
    }

    /** Fetch a single article by ID. */
    public static function get(int $id): ?array
    {
        return DB::queryOne('SELECT * FROM help_articles WHERE id = ?', [$id]);
    }

    // ── Write ─────────────────────────────────────────────────────────────────

    /** Insert or update an article. Returns the article ID. */
    public static function save(array $data, int $adminId): int
    {
        $id = (int)($data['id'] ?? 0);

        $type = in_array($data['type'] ?? '', self::TYPES, true) ? $data['type'] : 'guide';

        $fields = [
            'role'       => ($data['role'] ?? '') !== '' ? trim($data['role']) : null,
            'type'       => $type,
            'category'   => trim($data['category']  ?? '') ?: 'General',
            'title'      => trim($data['title']      ?? ''),
            'content'    => trim($data['content']    ?? ''),
            'sort_order' => (int)($data['sort_order'] ?? 0),
            'published'  => isset($data['published']) ? 1 : 0,
        ];

        if (!$fields['title']) {
            throw new \InvalidArgumentException('Title is required.');
        }

        if ($id) {
            $sets   = array_map(fn($k) => "{$k} = ?", array_keys($fields));
            $params = array_values($fields);
            $params[] = $id;
            DB::execute('UPDATE help_articles SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
            auditLog('update_help_article', 'help_articles', $id, ['title' => $fields['title']]);
            return $id;
        }

        $cols   = implode(', ', array_keys($fields));
        $places = implode(', ', array_fill(0, count($fields), '?'));
        $newId  = (int)DB::insert(
            "INSERT INTO help_articles ({$cols}) VALUES ({$places})",
            array_values($fields)
        );
        auditLog('create_help_article', 'help_articles', $newId, ['title' => $fields['title']]);
        return $newId;
    }

    /** Delete an article by ID. */
    public static function delete(int $id): void
    {
        $article = self::get($id);
        DB::execute('DELETE FROM help_articles WHERE id = ?', [$id]);
        auditLog('delete_help_article', 'help_articles', $id, ['title' => $article['title'] ?? '']);
    }

    /** Toggle the published flag for an article. */
    public static function togglePublished(int $id): void
    {
        DB::execute('UPDATE help_articles SET published = 1 - published WHERE id = ?', [$id]);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Group a flat array of article rows into:
     *   ['guide' => ['Category' => [...rows]], 'faq' => ['Category' => [...rows]]]
     */
    public static function groupByTypeAndCategory(array $rows): array
    {
        $grouped = ['guide' => [], 'faq' => []];
        foreach ($rows as $row) {
            $type     = $row['type']     ?? 'guide';
            $category = $row['category'] ?? 'General';
            if (!isset($grouped[$type][$category])) {
                $grouped[$type][$category] = [];
            }
            $grouped[$type][$category][] = $row;
        }
        return $grouped;
    }

    /** List of all distinct roles that have at least one help article, plus 'Global'. */
    public static function usedRoles(): array
    {
        $rows = DB::query(
            "SELECT DISTINCT COALESCE(role, '_global') AS r FROM help_articles ORDER BY r ASC",
            []
        );
        return array_column($rows, 'r');
    }
}
