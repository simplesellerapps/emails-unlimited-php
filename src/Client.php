<?php
declare(strict_types=1);

namespace EmailsUnlimited;

use InvalidArgumentException;

final class Client
{
    private readonly string $key;
    private readonly string $origin;
    public readonly Contacts $contacts;

    public function __construct(#[\SensitiveParameter] ?string $apiKey = null, ?string $baseUrl = null)
    {
        $this->key = self::header($apiKey ?? (string) getenv('PLATFORM_API_KEY'));
        $baseUrl ??= getenv('PLATFORM_API_BASE_URL') ?: 'https://emailingunlimited.com';
        if (!preg_match('~\A(?:https://[a-z0-9.-]+|http://(?:127\.0\.0\.1|localhost|\[::1\]))(?::[0-9]+)?/?\z~i', $baseUrl)) {
            throw new InvalidArgumentException('Expected an HTTPS origin or loopback HTTP origin');
        }
        $this->origin = rtrim($baseUrl, '/');
        $this->contacts = new Contacts($this);
    }

    public function __debugInfo(): array
    {
        return ['origin' => $this->origin];
    }

    private static function header(#[\SensitiveParameter] string $value): string
    {
        if (!preg_match('/\A[!-~]+\z/', $value)) {
            throw new InvalidArgumentException('Supply a nonempty key without whitespace or control characters');
        }
        return $value;
    }

    public function call(string $operation, array $input = [], ?string $idempotencyKey = null): mixed
    {
        [$verb, $path] = Routes::ALL[$operation] ?? throw new InvalidArgumentException('Unknown API operation');
        if ($operation === 'contacts.create' && ($input['properties'] ?? null) === []) {
            $input['properties'] = (object) [];
        }
        if (str_contains($path, '{id}')) {
            if (!preg_match('/\A[a-zA-Z0-9_-]+\z/', $input['id'] ?? '')) {
                throw new InvalidArgumentException('Invalid or missing id');
            }
            $path = str_replace('{id}', $input['id'], $path);
            unset($input['id']);
        }
        $headers = [
            'Authorization: Bearer ' . $this->key,
            'Api-Version: ' . Routes::VERSION,
            'Accept: application/json, application/problem+json',
            'User-Agent: platform-php/0.2.0 (PHP ' . PHP_VERSION . ')',
        ];
        $body = $key = null;
        if ($verb === 'POST') {
            $key = self::header($idempotencyKey ?? bin2hex(random_bytes(16)));
            $headers[] = 'Idempotency-Key: ' . $key;
            $headers[] = 'Content-Type: application/json';
            $body = json_encode((object) $input, JSON_THROW_ON_ERROR);
        } elseif ($input) {
            $path .= '?' . http_build_query($input, '', '&', PHP_QUERY_RFC3986);
        }

        for ($attempt = 0; ; ++$attempt) {
            $delay = null;
            $handle = curl_init($this->origin . $path);
            curl_setopt_array($handle, [
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$delay): int {
                    if (stripos($line, 'retry-after:') === 0) {
                        $value = trim(substr($line, 12));
                        if (preg_match('/^\d+$/', $value)) {
                            $delay = (int) $value;
                        } elseif (($timestamp = strtotime($value)) !== false) {
                            $delay = max(0, $timestamp - time());
                        }
                    }
                    return strlen($line);
                },
            ]);
            if ($body !== null) {
                curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
            }
            $raw = curl_exec($handle);
            $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            if ($raw === false) {
                if ($attempt === 2 || curl_errno($handle) === CURLE_PEER_FAILED_VERIFICATION) {
                    throw new SdkException('Connection failed', $key);
                }
            } else {
                $payload = json_decode($raw, true);
                if ($status >= 200 && $status < 300) {
                    if (($payload['ok'] ?? false) !== true || ($payload['operation'] ?? '') !== $operation
                        || !array_key_exists('data', $payload)) {
                        throw new SdkException('Unexpected API response', $key);
                    }
                    if ($operation === 'contacts.create' && array_key_exists('properties', $input)
                        && !is_array($payload['data']['properties'] ?? null)) {
                        throw new SdkException('Server did not return contact properties', $key);
                    }
                    return $payload['data'];
                }
                if ($attempt === 2 || ($status !== 429 && $status < 500) || $delay > 30) {
                    throw new ApiException($status, $payload['code'] ?? 'http_error', $payload['detail'] ?? null, $delay, $key);
                }
            }
            usleep((int) (($delay ?? 0.5 * 2 ** $attempt) * 1_000_000));
        }
    }
}
