<?php

declare(strict_types=1);

namespace App;

use LengthException;
use PDO;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Throwable;

use function dirname;
use function strlen;

final readonly class Library
{
    private PDO $db;
    private JsonEncoder $json;

    public function __construct()
    {
        $dir = $_SERVER['NATIVELLA_DATA_DIR'] ?? dirname(__DIR__) . '/var';
        [$target, $origin] = require dirname(__DIR__) . '/config/target.php';
        $name = $target === 'development' ? 'reading' : 'reading-' . hash('sha256', $target . '/' . $origin);
        $this->db = new PDO('sqlite:' . $dir . '/' . $name . '.sqlite');
        $this->json = new JsonEncoder();
        $this->db->exec('PRAGMA busy_timeout=2000;
            CREATE TABLE IF NOT EXISTS preferences (name TEXT PRIMARY KEY, value TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS stars (id TEXT PRIMARY KEY);
            CREATE TABLE IF NOT EXISTS editions (locale TEXT PRIMARY KEY, payload TEXT NOT NULL);
            CREATE TABLE IF NOT EXISTS images (key TEXT PRIMARY KEY, mime TEXT, bytes BLOB)');
    }

    public function preference(string $name, string $fallback): string
    {
        $q = $this->db->prepare('SELECT value FROM preferences WHERE name=?');
        $q->execute([$name]);

        return $q->fetchColumn() ?: $fallback;
    }

    public function set(string $name, string $value): void
    {
        $this->db->prepare('INSERT OR REPLACE INTO preferences VALUES (?,?)')->execute([$name, $value]);
    }

    public function star(string $id, bool $enabled): void
    {
        $this->db->prepare($enabled ? 'INSERT OR IGNORE INTO stars VALUES (?)' : 'DELETE FROM stars WHERE id=?')->execute([$id]);
    }

    public function stars(): array
    {
        return $this->db->query('SELECT id FROM stars')->fetchAll(PDO::FETCH_COLUMN);
    }

    public function edition(string $locale): array
    {
        $q = $this->db->prepare('SELECT payload FROM editions WHERE locale=?');
        $q->execute([$locale]);
        $raw = $q->fetchColumn();

        $data = $raw ? $this->json->decode($raw, 'json') : ['articles' => [], 'products' => [], 'pages' => [], 'time' => 0];
        $available = array_flip($this->db->query('SELECT key FROM images')->fetchAll(PDO::FETCH_COLUMN));
        foreach ($data['articles'] as &$item) {
            $item['files'] = array_filter($item['files'], static fn ($k): bool => isset($available[$k]));
        }
        unset($item);

        return $data;
    }

    public function image(string $key): ?array
    {
        $q = $this->db->prepare('SELECT mime,bytes FROM images WHERE key=?');
        $q->execute([$key]);

        return $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function clear(): void
    {
        $this->db->exec('BEGIN; DELETE FROM editions; DELETE FROM images; COMMIT; VACUUM');
    }

    public function replace(string $locale, array $data, array $images): void
    {
        $payload = $this->json->encode($data, 'json');
        if (strlen($payload) > 6291456) {
            throw new LengthException('Edition too large.');
        }
        $this->db->beginTransaction();

        try {
            $this->db->prepare('INSERT OR REPLACE INTO editions VALUES (?,?)')->execute([$locale, $payload]);
            $insert = $this->db->prepare('INSERT OR REPLACE INTO images VALUES (?,?,?)');
            foreach ($images as $key => [$type,$bytes]) {
                $insert->bindValue(1, $key);
                $insert->bindValue(2, $type);
                $insert->bindValue(3, $bytes, PDO::PARAM_LOB);
                $insert->execute();
            }
            $used = [];
            foreach (['fr', 'en', 'de'] as $lang) {
                foreach ($this->edition($lang)['articles'] as $article) {
                    $used += array_flip($article['files']);
                }
            }
            $total = 0;
            foreach ($this->db->query('SELECT key,length(bytes) AS size FROM images ORDER BY rowid DESC')->fetchAll() as $row) {
                if (!isset($used[$row['key']]) || $total + $row['size'] > 24 * 1024 * 1024) {
                    $this->db->prepare('DELETE FROM images WHERE key=?')->execute([$row['key']]);
                } else {
                    $total += $row['size'];
                }
            }
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();

            throw $e;
        }
    }
}
