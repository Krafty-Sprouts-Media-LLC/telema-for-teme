<?php

/**
 * Telema's direct connection, as its site connection guide describes it.
 *
 * @package TelemaForTeme
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema;

use JsonException;
use Teme\Contracts\Http\AnswerTooLarge;
use Teme\Contracts\Http\HostRefused;
use Teme\Contracts\Http\OutboundHttp;
use Teme\Contracts\Http\RequestFailed;

final readonly class Telema
{
    /** The status word that says only who wrote an article and what it's called, and leaves its keyword where it is. */
    public const string ONLY_AUTHOR = 'AUTHOR';

    /** An article in the trash, and one deleted for good. Neither moves its keyword. */
    public const string TRASHED = 'TRASHED';

    public const string DELETED = 'DELETED';

    private const int SECONDS = 10;

    public function __construct(private OutboundHttp $http, private Options $options) {}

    /** The name of the project this connects to. */
    public function project(): string
    {
        $project = $this->call('GET', '/health')['project'] ?? null;

        if (! is_array($project) || ! is_string($project['name'] ?? null)) {
            State::went(State::REFUSED);

            throw $this->notTelema();
        }
        State::project($project['name']);

        return $project['name'];
    }

    /** @return list<array{id: string, title: string, status: string, exact: bool}> */
    public function search(string $words, bool $unlinked = true): array
    {
        $query = http_build_query(['search' => $words] + ($unlinked ? ['unlinked' => '1'] : []));
        $found = [];

        foreach ((array) ($this->call('GET', '/tasks?'.$query)['data'] ?? []) as $row) {
            if (is_array($row) && is_string($row['id'] ?? null) && is_string($row['title'] ?? null)) {
                $found[] = [
                    'id' => $row['id'],
                    'title' => $row['title'],
                    'status' => (string) ($row['status'] ?? ''),
                    'exact' => ($row['match'] ?? null) === 'exact',
                ];
            }
        }

        return $found;
    }

    public function link(string $itemId, string $taskId): void
    {
        $this->call('POST', '/link', ['externalId' => $itemId, 'taskId' => $taskId], mayDecline: true);
    }

    /** Links the one keyword with this title, and answers its id. */
    public function linkByTitle(string $itemId, string $title): string
    {
        $data = $this->call('POST', '/link-by-title', ['externalId' => $itemId, 'title' => $title], mayDecline: true)['data'] ?? null;

        return is_array($data) && is_string($data['taskId'] ?? null) ? $data['taskId'] : throw $this->notTelema();
    }

    /**
     * Says how far along an article is. Answers where the keyword is, or null
     * when Telema has no link for the article.
     *
     * @param  string  $state  how far along it is, or ONLY_AUTHOR to leave the keyword where it is
     * @param  array{id: string, name: string}|null  $author  who wrote it, when readers are told
     * @param  string|null  $scheduledFor  when it goes live, in UTC, when that is known
     */
    public function status(string $itemId, string $state, ?string $url, ?string $publishedAt, ?array $author = null, ?string $title = null, ?string $scheduledFor = null): ?StatusAnswer
    {
        $data = $this->call('POST', '/status', ['externalId' => $itemId, 'status' => $state]
            + ($title === null || $title === '' ? [] : ['title' => $title])
            + ($url === null ? [] : ['url' => $url])
            + ($publishedAt === null ? [] : ['publishedAt' => $publishedAt])
            + ($scheduledFor === null ? [] : ['scheduledFor' => $scheduledFor])
            + ($author === null ? [] : ['author' => $author]), mayDecline: true)['data'] ?? null;

        if (! is_array($data)) {
            throw $this->notTelema();
        }

        return ($data['linked'] ?? false) === true ? StatusAnswer::from($data) : null;
    }

    public function unlink(string $itemId): void
    {
        $this->call('POST', '/unlink', ['externalId' => $itemId]);
    }

    /**
     * Asks Telema, and notes for the plugin's page how that went.
     *
     * @param  array<string, mixed>  $body
     *
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, array $body = [], bool $mayDecline = false): array
    {
        try {
            $answer = $this->ask($method, $path, $body, $mayDecline);
        } catch (TelemaAway $away) {
            State::went(State::AWAY);

            throw $away;
        } catch (TelemaRefused $refused) {
            State::went(State::REFUSED);

            throw $refused;
        } catch (TelemaDeclined $declined) {
            State::went(State::ANSWERED);

            throw $declined;
        }
        State::went(State::ANSWERED);

        return $answer;
    }

    /**
     * @param  array<string, mixed>  $body
     *
     * @return array<string, mixed>
     */
    private function ask(string $method, string $path, array $body, bool $mayDecline): array
    {
        if (! $this->options->ready()) {
            throw new TelemaRefused('Telema isn’t connected yet. Add its address, project id and secret in the settings.');
        }

        $url = $this->options->address().'/api/sites/'.rawurlencode($this->options->project()).$path;
        $headers = ['Authorization' => 'Bearer '.$this->options->secret(), 'Accept' => 'application/json'];

        try {
            $answer = $method === 'GET'
                ? $this->http->get($url, $headers, self::SECONDS)
                : $this->http->postJson($url, $body, $headers, self::SECONDS);
        } catch (HostRefused) {
            throw new TelemaRefused('Teme may not reach that Telema address. Check it starts with https:// and save the settings again.');
        } catch (RequestFailed|AnswerTooLarge) {
            throw TelemaAway::now();
        }

        if ($answer->status === 429 || $answer->status >= 500) {
            throw TelemaAway::now();
        }
        if ($answer->status === 401) {
            throw new TelemaRefused('Telema refused the project id or secret. Replace the secret in Telema, then save the new one here.');
        }

        try {
            $json = $answer->json();
        } catch (JsonException) {
            throw $this->notTelema();
        }
        if (! is_array($json)) {
            throw $this->notTelema();
        }
        if ($answer->status >= 400) {
            $why = is_string($json['error'] ?? null) ? $json['error'] : 'Telema said no.';

            throw $mayDecline ? new TelemaDeclined($why) : new TelemaRefused($why);
        }

        return $json;
    }

    private function notTelema(): TelemaRefused
    {
        return new TelemaRefused('The address answered, but it isn’t Telema. Check the address in the settings.');
    }
}
