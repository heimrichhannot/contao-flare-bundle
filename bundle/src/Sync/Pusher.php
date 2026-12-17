<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Sync;

use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Sends a snapshot to every follower (`POST http://<service>/_sandbox/apply` on the compose network, all at once)
 * and records the outcome per follower in the state `followers`.
 */
final class Pusher
{
    private const TIMEOUT = 10;

    private readonly HttpClientInterface $client;

    /** @var list<string> */
    private readonly array $followers;

    private readonly string $token;

    /**
     * @param list<string>|null $followers Compose service names; null: `SANDBOX_INSTANCES` without this instance
     */
    public function __construct(
        private readonly State $state,
        ?HttpClientInterface $client = null,
        ?array $followers = null,
        ?string $token = null,
    ) {
        $this->client = $client ?? HttpClient::create();
        $this->followers = $followers ?? array_values(array_diff(
            preg_split('/\s+/', (string) \getenv('SANDBOX_INSTANCES'), -1, \PREG_SPLIT_NO_EMPTY) ?: [],
            [(string) \getenv('SANDBOX_INSTANCE')],
        ));
        $this->token = $token ?? (string) \getenv('SANDBOX_TOKEN');
    }

    /**
     * @return array<string, string|null> Follower => error, null when it applied the snapshot or already had a newer
     *         one (204)
     */
    public function push(Snapshot $snapshot): array
    {
        $body = $snapshot->toJson();
        /** @var array<string, ResponseInterface> $responses */
        $responses = [];

        foreach ($this->followers as $follower) {
            $responses[$follower] = $this->client->request('POST', sprintf('http://%s/_sandbox/apply', $follower), [
                'headers' => [
                    'Host' => $follower . '.flare-sandbox.localhost',
                    'Content-Type' => 'application/json',
                    'X-Sandbox-Token' => $this->token,
                ],
                'body' => $body,
                'timeout' => self::TIMEOUT,
                'max_duration' => self::TIMEOUT,
            ]);
        }

        $errors = [];
        $entries = [];

        foreach ($responses as $follower => $response) {
            $entries[$follower] = $this->outcome($response, $snapshot->generation);
            $errors[$follower] = $entries[$follower]['error'];
        }

        $this->record($entries, $snapshot->generation);

        return $errors;
    }

    /**
     * @return array{pushed: int, generation: int|null, error: string|null, warnings: int}
     */
    private function outcome(ResponseInterface $response, int $generation): array
    {
        $entry = ['pushed' => $generation, 'generation' => null, 'error' => null, 'warnings' => 0];

        try {
            $status = $response->getStatusCode();
            $content = $response->getContent(false);
        } catch (ExceptionInterface $e) {
            return ['error' => $e->getMessage()] + $entry;
        }

        $data = json_decode($content, true);

        return match (true) {
            200 === $status => [
                'generation' => $generation,
                'warnings' => \is_array($data['warnings'] ?? null) ? \count($data['warnings']) : 0,
            ] + $entry,
            // The follower has this generation or a newer one: its known generation stays as recorded.
            204 === $status => $entry,
            default => [
                'error' => sprintf(
                    'HTTP %d: %s',
                    $status,
                    \is_string($data['error'] ?? null) ? $data['error'] : substr($content, 0, 500),
                ),
            ] + $entry,
        };
    }

    /**
     * Updates the followers' entries, unless a push of a newer generation already recorded its outcome.
     *
     * @param array<string, array{pushed: int, generation: int|null, error: string|null, warnings: int}> $entries
     */
    private function record(array $entries, int $generation): void
    {
        $this->state->exclusively('followers', function () use ($entries, $generation): void {
            $followers = json_decode($this->state->get('followers') ?? '', true);
            $followers = \is_array($followers) ? $followers : [];

            foreach ($entries as $follower => $entry) {
                $previous = \is_array($followers[$follower] ?? null) ? $followers[$follower] : [];

                if (($previous['pushed'] ?? 0) > $generation) {
                    continue;
                }

                $entry['generation'] ??= $previous['generation'] ?? null;
                $followers[$follower] = $entry;
            }

            $this->state->set('followers', json_encode($followers, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE));
        });
    }
}
