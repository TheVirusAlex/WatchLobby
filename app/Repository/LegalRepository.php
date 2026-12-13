<?php

namespace App\Repository;

use App\Core\Database as db;

class LegalRepository{

    public function accepted(string $actor, string $tos, string $privacy): bool{
        $sql = "SELECT COUNT(*) FROM legal_acceptances a JOIN legal_documents d ON d.id = a.document_id WHERE a.actor_key = ? AND ((d.document_type = 'tos' AND d.content_hash = ?) OR (d.document_type = 'privacy' AND d.content_hash = ?))";
        return (int)db::executeQuery($sql, [$actor, $tos, $privacy])->fetchColumn() === 2;
    }

    public function saveDocument(string $type, array $doc): int{
        db::executeQuery('INSERT INTO legal_documents (document_type, content_hash, content) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)', [$type, $doc['hash'], $doc['content']]);
        return db::lastInsertId();
    }

    public function saveAcceptance(string $actor, int $id, string $type): void{
        db::executeQuery('INSERT INTO legal_acceptances (actor_key, document_id, acceptance_type, age_confirmed) VALUES (?, ?, ?, 1) ON DUPLICATE KEY UPDATE id = id', [$actor, $id, $type]);
    }
}
