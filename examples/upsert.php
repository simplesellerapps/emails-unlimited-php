<?php
require __DIR__ . '/../vendor/autoload.php';

$client = new EmailsUnlimited\Client();
$contact = $client->contacts->upsert([
    'email' => 'robin@example.org',
    'first_name' => 'Robin',
    'tags' => ['trial'],
    'properties' => [
        'plan' => 'premium', 'loyalty_points' => 150,
        'is_vip' => true, 'renewal_date' => '2027-12-01',
    ],
]);
echo $contact['id'], PHP_EOL;
