<?php
require __DIR__ . '/../vendor/autoload.php';

$client = new EmailsUnlimited\Client();
$contact = $client->contacts->upsert([
    'email' => 'robin@example.org',
    'first_name' => 'Robin',
    'tags' => ['trial'],
]);
echo $contact['id'], PHP_EOL;
