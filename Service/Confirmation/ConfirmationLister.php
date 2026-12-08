<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Confirmation;

use Doctrine\DBAL\Connection;
use Mautic\CoreBundle\Helper\EncryptionHelper;

/**
 * Read side of the dryRun confirmation keys (mcp_confirmations): the list behind the "Chaves de confirmação" screen, GET /api/mcp/confirmations
 * and the confirmations_list tool, plus the "discard" of a key (the same as answering "não"). Never applies a key. A caller who is not an admin
 * only sees (and discards) their own keys; the arguments are shown as a short summary, secrets masked.
 */
class ConfirmationLister
{
    public const MAX_LIMIT     = 100;
    public const STATUS_PENDING = 'pending';
    public const STATUS_EXPIRED = 'expired';

    /** Argument names never shown. */
    private const SECRETS = ['password', 'plainPassword', 'token', 'secret'];

    private const SUMMARY_LENGTH = 160;

    public function __construct(private Connection $db, private EncryptionHelper $encryption, private ConfirmationService $confirmations, private ?string $tablePrefix = null)
    {
    }

    /**
     * @param int|null $userId           only the keys of this user; null = everyone's
     * @param string   $search           part of the key; '' = no filter
     * @param bool     $answerableCheck  adds "answerableHere" (the key would answer for the current user and OAuth client; false for an expired key)
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, limit: int}
     */
    public function list(?int $userId, string $search = '', int $page = 1, int $limit = 30, bool $answerableCheck = false): array
    {
        $page  = max(1, $page);
        $limit = min(self::MAX_LIMIT, max(1, $limit));

        [$where, $params] = $this->where($userId, $search);
        $total            = (int) $this->db->fetchOne('SELECT COUNT(*) FROM '.$this->table().' c'.$where, $params);
        $rows             = $this->db->fetchAllAssociative($this->select().$where.' ORDER BY c.created_at DESC, c.id LIMIT '.$limit.' OFFSET '.(($page - 1) * $limit), $params);

        $here = $answerableCheck ? $this->here() : null;

        return ['items' => array_map(fn (array $row): array => $this->item($row, $here), $rows), 'total' => $total, 'page' => $page, 'limit' => $limit];
    }

    /** True for a full key (a UUID), as opposed to a part of one. */
    public static function isFullKey(string $key): bool
    {
        return 1 === preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/', $key);
    }

    /**
     * The list for the REST route and the tool (answerableHere on); a full key also gets "lookup" (found or missing).
     *
     * @return array<string, mixed>
     */
    public function listWithLookup(?int $userId, string $key, int $page, int $limit, int $callerId, bool $admin): array
    {
        $result = $this->list($userId, $key, $page, $limit, true);
        if (self::isFullKey($key)) {
            $result['lookup'] = $this->lookup($key, $callerId, $admin, true);
        }

        return $result;
    }

    /**
     * What a pasted key is for the caller: found (status pending|expired, of anyone for an admin) or missing. A non-admin cannot tell "missing" from "of another user".
     *
     * @return array{state: 'found'|'missing', item?: array<string, mixed>}
     */
    public function lookup(string $key, int $callerId, bool $admin, bool $answerableCheck = false): array
    {
        $row = $this->db->fetchAssociative($this->select().' WHERE c.id = ?', [strtolower(trim($key))]);
        if (!is_array($row)) {
            return ['state' => 'missing'];
        }
        $own = (int) $row['user_id'] === $callerId;
        if (!$own && !$admin) {
            return ['state' => 'missing'];
        }

        return ['state' => 'found', 'item' => $this->item($row, $own && $answerableCheck ? $this->here() : null)];
    }

    /** Deletes the key when it is the caller's (or the caller is an admin); true when a row was deleted. */
    public function discard(string $key, int $callerId, bool $admin): bool
    {
        $sql    = 'DELETE FROM '.$this->table().' WHERE id = ?';
        $params = [strtolower(trim($key))];
        if (!$admin) {
            $sql .= ' AND user_id = ?';
            $params[] = $callerId;
        }

        return $this->db->executeStatement($sql, $params) > 0;
    }

    /**
     * The users that own a key (id => name), for the admin's filter.
     *
     * @return array<int, string>
     */
    public function users(): array
    {
        $p    = $this->tablePrefix ?? '';
        $rows = $this->db->fetchAllAssociative('SELECT DISTINCT c.user_id, u.username, u.first_name, u.last_name FROM '.$this->table().' c LEFT JOIN '.$p.'users u ON u.id = c.user_id ORDER BY u.first_name, u.last_name');
        $out  = [];
        foreach ($rows as $row) {
            $name                    = trim(((string) ($row['first_name'] ?? '')).' '.((string) ($row['last_name'] ?? '')));
            $out[(int) $row['user_id']] = '' !== $name ? $name : ((string) ($row['username'] ?? '') ?: '#'.$row['user_id']);
        }

        return $out;
    }

    private function select(): string
    {
        $p = $this->tablePrefix ?? '';

        return 'SELECT c.id, c.tool, c.args, c.user_id, c.client_id, c.channel, c.created_at, c.expires_at, u.username, u.first_name, u.last_name, o.name AS client_name'
            .' FROM '.$this->table().' c'
            .' LEFT JOIN '.$p.'users u ON u.id = c.user_id'
            .' LEFT JOIN '.$p.'oauth2_clients o ON o.id = CAST(c.client_id AS UNSIGNED)';
    }

    /**
     * @return array{0: string, 1: list<int|string>}
     */
    private function where(?int $userId, string $search): array
    {
        $parts  = [];
        $params = [];
        if (null !== $userId) {
            $parts[]  = 'c.user_id = ?';
            $params[] = $userId;
        }
        $search = strtolower(trim($search));
        if ('' !== $search) {
            $parts[]  = 'c.id LIKE ?';
            $params[] = '%'.addcslashes($search, '%_\\').'%';
        }

        return [[] === $parts ? '' : ' WHERE '.implode(' AND ', $parts), $params];
    }

    /**
     * The caller's user and OAuth client, resolved once per request (clientId() queries the DB).
     *
     * @return array{userId: int, clientId: string|null}
     */
    private function here(): array
    {
        return ['userId' => $this->confirmations->userId(), 'clientId' => $this->confirmations->clientId()];
    }

    /**
     * @param array<string, mixed> $row
     * @param array{userId: int, clientId: string|null}|null $here
     *
     * @return array<string, mixed>
     */
    private function item(array $row, ?array $here): array
    {
        $utc     = new \DateTimeZone('UTC');
        $created = new \DateTimeImmutable((string) $row['created_at'], $utc);
        $expires = new \DateTimeImmutable((string) $row['expires_at'], $utc);
        $pending = $expires > new \DateTimeImmutable('now', $utc);
        $args    = $this->encryption->decrypt((string) $row['args']);
        $name    = trim(((string) ($row['first_name'] ?? '')).' '.((string) ($row['last_name'] ?? '')));

        $item = [
            'key'       => (string) $row['id'],
            'tool'      => (string) $row['tool'],
            'summary'   => $this->summary(is_array($args) ? $args : []),
            'userId'    => (int) $row['user_id'],
            'user'      => '' !== $name ? $name : (string) ($row['username'] ?? ''),
            'clientId'  => null === $row['client_id'] ? null : (string) $row['client_id'],
            'client'    => null === $row['client_name'] ? null : (string) $row['client_name'],
            'channel'   => (string) $row['channel'],
            'createdAt' => $created->format(\DATE_ATOM),
            'expiresAt' => $expires->format(\DATE_ATOM),
            'status'    => $pending ? self::STATUS_PENDING : self::STATUS_EXPIRED,
        ];
        if (null !== $here) {
            $item['answerableHere'] = $pending && (int) $row['user_id'] === $here['userId'] && ($row['client_id'] ?? null) === $here['clientId'];
        }

        return $item;
    }

    /**
     * "name=value, name=value": scalars as they are, lists and objects counted, secrets masked, cut at SUMMARY_LENGTH.
     *
     * @param array<mixed> $args
     */
    private function summary(array $args): string
    {
        $parts = [];
        foreach ($args as $name => $value) {
            $name = (string) $name;
            if (in_array($name, self::SECRETS, true)) {
                $text = '***';
            } elseif (is_array($value)) {
                $text = array_is_list($value) ? '['.count($value).']' : '{'.count($value).'}';
            } elseif (is_bool($value)) {
                $text = $value ? 'true' : 'false';
            } elseif (null === $value) {
                $text = 'null';
            } else {
                $text = (string) $value;
            }
            $parts[] = $name.'='.$text;
        }
        $summary = implode(', ', $parts);

        return mb_strlen($summary) > self::SUMMARY_LENGTH ? mb_substr($summary, 0, self::SUMMARY_LENGTH - 1).'…' : $summary;
    }

    private function table(): string
    {
        return ($this->tablePrefix ?? '').ConfirmationService::TABLE;
    }
}
