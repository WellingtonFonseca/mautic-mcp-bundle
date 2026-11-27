<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Mcp\Tool;

use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\LeadBundle\Model\LeadModel;

class SearchContactsTool implements AnnotatedToolInterface
{
    private const DEFAULT_LIMIT = 10;
    private const MAX_LIMIT     = 50;

    public function __construct(
        private LeadModel $leadModel,
        private CorePermissions $permissions,
        private ?UserHelper $userHelper = null,
    ) {
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => true];
    }

    public function name(): string
    {
        return 'search_contacts';
    }

    public function description(): string
    {
        return 'Search Mautic contacts by name, e-mail or company (free text in "query") or by exact e-mail ("email"). Read-only. Returns at most "limit" contacts (1-50, default 10), most recently active first.';
    }

    public function inputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'query' => ['type' => 'string', 'description' => 'Free text: name, e-mail or company.'],
                'email' => ['type' => 'string', 'description' => 'Exact e-mail address.'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_LIMIT, 'default' => self::DEFAULT_LIMIT],
            ],
            'additionalProperties' => false,
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type'       => 'object',
            'properties' => [
                'total'    => ['type' => 'integer'],
                'count'    => ['type' => 'integer'],
                'contacts' => [
                    'type'  => 'array',
                    'items' => [
                        'type'       => 'object',
                        'properties' => [
                            'id'           => ['type' => 'integer'],
                            'email'        => ['type' => ['string', 'null']],
                            'firstname'    => ['type' => ['string', 'null']],
                            'lastname'     => ['type' => ['string', 'null']],
                            'company'      => ['type' => ['string', 'null']],
                            'phone'        => ['type' => ['string', 'null']],
                            'points'       => ['type' => 'integer'],
                            'dateModified' => ['type' => ['string', 'null']],
                        ],
                    ],
                ],
            ],
            'required' => ['total', 'count', 'contacts'],
        ];
    }

    public function call(array $args): array
    {
        $onlyOwn = false;
        if (!$this->permissions->isGranted('lead:leads:viewother')) {
            if (!$this->permissions->isGranted('lead:leads:viewown')) {
                return $this->error('You do not have permission to view contacts.');
            }
            $onlyOwn = true;
        }

        if ($unknown = array_diff(array_keys($args), ['query', 'email', 'limit'])) {
            return $this->error('Unknown argument: '.implode(', ', $unknown).'.');
        }

        $query = isset($args['query']) && is_string($args['query']) ? trim($args['query']) : '';
        $email = isset($args['email']) && is_string($args['email']) ? trim($args['email']) : '';
        if ('' === $query && '' === $email) {
            return $this->error('Provide "query" or "email".');
        }

        if (isset($args['limit']) && !is_int($args['limit']) && !(is_string($args['limit']) && ctype_digit($args['limit']))) {
            return $this->error('"limit" must be an integer.');
        }

        $limit = isset($args['limit']) ? (int) $args['limit'] : self::DEFAULT_LIMIT;
        $limit = max(1, min(self::MAX_LIMIT, $limit));

        $string = '!is:anonymous';
        if ('' !== $email) {
            $string .= ' email:"'.$this->escape($email).'"';
        }
        if ('' !== $query) {
            $string .= ' "'.$this->escape($query).'"';
        }

        $filter = ['string' => $string];
        if ($onlyOwn) {
            $filter['force'] = [[
                'column' => 'l.owner_id',
                'expr'   => 'eq',
                'value'  => $this->userHelper?->getUser()?->getId() ?? 0,
            ]];
        }

        $found = $this->leadModel->getEntities([
            'filter'         => $filter,
            'limit'          => $limit,
            'start'          => 0,
            'orderBy'        => 'l.last_active',
            'orderByDir'     => 'DESC',
            'withTotalCount' => true,
        ]);

        $contacts = array_map($this->mapContact(...), array_values((array) ($found['results'] ?? [])));
        $content  = [
            'total'    => (int) ($found['count'] ?? count($contacts)),
            'count'    => count($contacts),
            'contacts' => $contacts,
        ];

        return [
            'isError'           => false,
            'structuredContent' => $content,
            'content'           => [['type' => 'text', 'text' => json_encode($content, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]],
        ];
    }

    private function escape(string $value): string
    {
        return str_replace('%', '\\%', str_replace(['\\', '"'], '', $value));
    }

    /**
     * @param object|array<string, mixed> $contact
     *
     * @return array<string, mixed>
     */
    private function mapContact(mixed $contact): array
    {
        if (is_array($contact)) {
            $get = static fn (string $key) => $contact[$key] ?? null;
            $id  = $contact['id'] ?? null;
            $pts = $contact['points'] ?? 0;
            $mod = $contact['dateModified'] ?? null;
        } else {
            $get = static fn (string $key) => $contact->getFieldValue($key);
            $id  = $contact->getId();
            $pts = $contact->getPoints();
            $mod = $contact->getDateModified();
        }

        return [
            'id'           => (int) $id,
            'email'        => $get('email'),
            'firstname'    => $get('firstname'),
            'lastname'     => $get('lastname'),
            'company'      => $get('company'),
            'phone'        => $get('phone'),
            'points'       => (int) $pts,
            'dateModified' => $mod instanceof \DateTimeInterface ? $mod->format(\DATE_ATOM) : $mod,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function error(string $message): array
    {
        return ['isError' => true, 'content' => [['type' => 'text', 'text' => $message]]];
    }
}
