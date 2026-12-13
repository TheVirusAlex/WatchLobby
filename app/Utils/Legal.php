<?php

namespace App\Utils;

use App\Core\Database as db;
use App\Repository\LegalRepository;

class Legal{

    public static function actor(array $identity): string{
        return $identity['user_id'] !== null ? 'u:' . $identity['user_id'] : 'g:' . $identity['guest_token_hash'];
    }

    private static ?array $snapshot = null;

    // В Workerman снимок общий только для одной проверки подключений.
    public static function refresh(): void{
        self::$snapshot = null;
    }

    public static function hashes(): array{
        return array_column(self::documents(), 'hash');
    }

    private static function documents(): array{

        if(self::$snapshot !== null) return self::$snapshot;

        $docs = [];
        foreach(['tos', 'privacy'] as $type){
            $text = file_get_contents(__DIR__ . '/../../public/' . $type . '.txt');
            if($text === false || $text === ''){
                throw new \RuntimeException('Юридический документ недоступен.');
            }
            $docs[$type] = ['content' => $text, 'hash' => hash('sha256', $text)];
        }
        return self::$snapshot = $docs;
    }

    public static function revision(): string{
        return hash('sha256', implode(':', self::hashes()));
    }

    public static function validForm(?array $docs = null): bool{

        return ($_POST['legal_tos'] ?? '') === '1' && ($_POST['legal_privacy'] ?? '') === '1'
            && ($_POST['legal_age'] ?? '') === '1' && is_string($_POST['legal_revision'] ?? null)
            && hash_equals(hash('sha256', implode(':', array_column($docs ?? self::documents(), 'hash'))), $_POST['legal_revision']);
    }

    public static function accepted(string $actor): bool{

        $docs = self::documents();
        return (new LegalRepository())->accepted($actor, $docs['tos']['hash'], $docs['privacy']['hash']);
    }

    public static function page(string $type): array{

        $text = self::documents()[$type]['content'];
        $lines = preg_split('/\R/u', trim($text));
        $page = ['title' => array_shift($lines), 'meta' => [], 'sections' => []];
        $number = 0;
        foreach($lines as $line){
            if(trim($line) === '') continue;
            if(preg_match('/^(\d+)\. (.+)$/u', $line, $match)){
                $number = (int)$match[1];
                $page['sections'][$number] = ['heading' => $line, 'paragraphs' => []];
            }elseif($number === 0){
                $page['meta'][] = $line;
            }else{
                $page['sections'][$number]['paragraphs'][] = $line;
            }
        }
        return $page;
    }

    public static function linkify(string $text): string{

        $parts = preg_split('~(https://[^\s<]+|[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,})~u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $result = '';
        foreach($parts as $index => $part){
            if($index % 2 === 0){
                $result .= htmlspecialchars($part);
                continue;
            }
            $link = rtrim($part, '.,;:)');
            $suffix = substr($part, strlen($link));
            $href = str_starts_with($link, 'https://') ? $link : 'mailto:' . $link;
            $result .= '<a href="' . htmlspecialchars($href) . '">' . htmlspecialchars($link) . '</a>' . htmlspecialchars($suffix);
        }
        return $result;
    }

    // Для атомарности с созданием аккаунта транзакцию открывает вызывающий код.
    public static function record(string $actor): void{

        $docs = self::documents();
        if(!self::validForm($docs)){
            throw new \DomainException('Подтвердите актуальные документы и возраст.');
        }
        self::recordDocuments($actor, $docs);
    }

    // При регистрации эти редакции документов уже приняты в серверной сессии.
    public static function recordRevision(string $actor, string $revision): void{

        $docs = self::documents();
        if(!hash_equals(hash('sha256', implode(':', array_column($docs, 'hash'))), $revision)){
            throw new \DomainException('Документы изменились. Повторите регистрацию.');
        }
        self::recordDocuments($actor, $docs);
    }

    private static function recordDocuments(string $actor, array $docs): void{

        $repository = new LegalRepository();
        foreach($docs as $type => $doc){
            $id = $repository->saveDocument($type, $doc);
            $repository->saveAcceptance($actor, $id, $type === 'privacy' ? 'acknowledged' : 'accepted');
        }
        db::afterCommit(static fn() => Logger::write('legal', 'documents_accepted', ['user_id' => str_starts_with($actor, 'u:') ? (int)substr($actor, 2) : null]));
    }
}
