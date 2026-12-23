<?php
require __DIR__ . '/../vendor/autoload.php';

$client = new EmailsUnlimited\Client('sk_test_example', 'http://127.0.0.1:18444');
$rows = $client->contacts->upsertMany([
    ['email' => 'retry@example.org', 'idempotency_key' => 'job-1',
     'properties' => ['plan' => null, 'is_vip' => false, 'interests' => ['art', 'music'], 'profile' => ['count' => 0]]],
    ['email' => 'second@example.org'],
]);
if (array_column($rows, 'id') !== ['ct_retry', 'ct_second']) throw new Exception('Unexpected bulk result');
if ($rows[0]['properties']['is_vip'] !== false) throw new Exception('Unexpected properties');
$all = iterator_to_array($client->contacts->each(['tag' => 'trial & vip', 'limit' => 1]), false);
if (array_column($all, 'id') !== ['ct_1']) throw new Exception('Unexpected pagination');
$pages = iterator_to_array($client->contacts->each(['tag' => 'multiple', 'limit' => 1]));
if (array_column($pages, 'id') !== ['ct_1', 'ct_2']) throw new Exception('Collecting pages overwrote a contact');
if ($client->call('campaigns.get', ['id' => 'cmp_42'])['id'] !== 'cmp_42') throw new Exception('Wrong ID');
try {
    $client->contacts->upsert(['email' => 'invalid']);
    throw new Exception('Expected a validation error');
} catch (EmailsUnlimited\ApiException $e) {
    if ($e->status !== 422 || $e->problemCode !== 'validation_failed' || !$e->idempotencyKey) throw $e;
}
try {
    $client->contacts->upsert(['email' => 'legacy@example.org', 'properties' => ['plan' => 'trial']]);
    throw new Exception('Expected an unsupported properties error');
} catch (EmailsUnlimited\SdkException $e) {
    if (!$e->idempotencyKey || !str_contains($e->getMessage(), 'properties')) throw $e;
}
