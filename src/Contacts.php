<?php
declare(strict_types=1);

namespace EmailsUnlimited;

final class Contacts
{
    public function __construct(private readonly Client $client) {}

    public function upsert(array $fields): array
    {
        $key = $fields['idempotency_key'] ?? null;
        unset($fields['idempotency_key']);
        return $this->client->call('contacts.create', $fields, $key);
    }

    public function upsertMany(iterable $rows): array
    {
        $results = [];
        foreach ($rows as $row) {
            $results[] = $this->upsert($row);
        }
        return $results;
    }

    public function list(array $filters = []): array
    {
        $filters += ['page' => 1, 'limit' => 50];
        foreach (['page' => 1000000, 'limit' => 250] as $name => $max) {
            if (!is_int($filters[$name]) || $filters[$name] < 1 || $filters[$name] > $max) {
                throw new \InvalidArgumentException("Invalid $name");
            }
        }
        return $this->client->call('contacts.list', $filters);
    }

    public function each(array $filters = []): \Generator
    {
        $filters += ['page' => 1, 'limit' => 50];
        do {
            $rows = $this->list($filters);
            // Keep keys increasing across pages for iterator_to_array().
            foreach ($rows as $row) {
                yield $row;
            }
            ++$filters['page'];
        } while (count($rows) === $filters['limit']);
    }
}
