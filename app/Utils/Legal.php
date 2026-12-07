<?php

namespace App\Utils;

use App\Core\Database as db;

class Legal
{
    public static function actor(array $identity): string
    {
        return $identity['user_id'] !== null ? 'u:' . $identity['user_id'] : 'g:' . $identity['guest_token_hash'];
    }

    private static function documents(): array
    {
        $docs = [];
        foreach (['tos', 'privacy'] as $type) {
            $text = file_get_contents(__DIR__ . '/../../public/' . $type . '.txt');
            if ($text === false || $text === '') {
                throw new \RuntimeException('Юридический документ недоступен.');
            }
            $docs[$type] = ['content' => $text, 'hash' => hash('sha256', $text)];
        }
        return $docs;
    }

    public static function revision(): string
    {
        return hash('sha256', implode(':', array_column(self::documents(), 'hash')));
    }

    public static function validForm(?array $docs = null): bool
    {
        return ($_POST['legal_tos'] ?? '') === '1' && ($_POST['legal_privacy'] ?? '') === '1'
            && ($_POST['legal_age'] ?? '') === '1' && is_string($_POST['legal_revision'] ?? null)
            && hash_equals(hash('sha256', implode(':', array_column($docs ?? self::documents(), 'hash'))), $_POST['legal_revision']);
    }

    public static function accepted(string $actor): bool
    {
        $docs = self::documents();
        return (int)db::executeQuery("SELECT COUNT(*) FROM legal_acceptances a JOIN legal_documents d ON d.id = a.document_id WHERE a.actor_key = ? AND ((d.document_type = 'tos' AND d.content_hash = ?) OR (d.document_type = 'privacy' AND d.content_hash = ?))", [$actor, $docs['tos']['hash'], $docs['privacy']['hash']])->fetchColumn() === 2;
    }

    public static function page(string $type): array
    {
        $text = self::documents()[$type]['content'];
        $lines = preg_split('/\R/u', trim($text));
        $page = ['title' => array_shift($lines), 'meta' => [], 'sections' => []];
        $number = 0;
        foreach ($lines as $line) {
            if (trim($line) === '') continue;
            if (preg_match('/^(\d+)\. (.+)$/u', $line, $match)) {
                $number = (int)$match[1];
                $page['sections'][$number] = ['heading' => $line, 'paragraphs' => []];
            } elseif ($number === 0) {
                $page['meta'][] = $line;
            } else {
                $page['sections'][$number]['paragraphs'][] = $line;
            }
        }
        return $page;
    }

    public static function linkify(string $text): string
    {
        $parts = preg_split('~(https://[^\s<]+|[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,})~u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $result = '';
        foreach ($parts as $index => $part) {
            if ($index % 2 === 0) { $result .= htmlspecialchars($part); continue; }
            $link = rtrim($part, '.,;:)');
            $suffix = substr($part, strlen($link));
            $href = str_starts_with($link, 'https://') ? $link : 'mailto:' . $link;
            $result .= '<a href="' . htmlspecialchars($href) . '">' . htmlspecialchars($link) . '</a>' . htmlspecialchars($suffix);
        }
        return $result;
    }

    // Caller owns the transaction if atomicity with account creation is needed.
    public static function record(string $actor): void
    {
        $docs = self::documents();
        if (!self::validForm($docs)) {
            throw new \DomainException('Подтвердите актуальные документы и возраст.');
        }
        foreach ($docs as $type => $doc) {
            db::executeQuery('INSERT INTO legal_documents (document_type, content_hash, content) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE id = id', [$type, $doc['hash'], $doc['content']]);
            $id = db::executeQuery('SELECT id FROM legal_documents WHERE document_type = ? AND content_hash = ?', [$type, $doc['hash']])->fetchColumn();
            db::executeQuery('INSERT INTO legal_acceptances (actor_key, document_id, acceptance_type, age_confirmed) VALUES (?, ?, ?, 1) ON DUPLICATE KEY UPDATE id = id', [$actor, $id, $type === 'privacy' ? 'acknowledged' : 'accepted']);
        }
    }
}
