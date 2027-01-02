<?php

/**
 * A stand-in for Telema's direct connection, answering as its guide says.
 *
 * @package TelemaForTeme
 *
 * @since   1.0.0
 */

declare(strict_types=1);

namespace KraftySprouts\Telema\Tests\Support;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

final class FakeTelema
{
    public const string HOST = 'telema.example.com';

    public const string SECRET = 'a-test-secret';

    private const array STATUS = ['DRAFT' => 'inProgress', 'REVIEW' => 'pending', 'SCHEDULED' => 'scheduled', 'PUBLISHED' => 'published'];

    /** @var array<string, array{title: string, status: string}> */
    public array $keywords = [];

    /** @var array<string, string> article to keyword */
    public array $links = [];

    /** @var list<array{path: string, body: array<string, mixed>}> */
    public array $calls = [];

    public bool $away = false;

    public bool $notTelema = false;

    /** One before 0.106: a keyword has one article, and a gone article means nothing to it. */
    public bool $old = false;

    /** Away for statuses only: it linked, then went. */
    public bool $statusAway = false;

    /** @var list<string> the people an author can be matched to, by name */
    public array $people = [];

    /** @var array<string, string> keyword to its writer */
    public array $writers = [];

    public function __construct()
    {
        Http::fake(fn (Request $request): PromiseInterface => $this->answer($request));
    }

    public function keyword(string $id, string $title, string $status = 'todo'): self
    {
        $this->keywords[$id] = ['title' => $title, 'status' => $status];

        return $this;
    }

    /** @return list<array<string, mixed>> the bodies sent to one route */
    public function sent(string $path): array
    {
        return array_values(array_map(
            fn (array $call): array => $call['body'],
            array_filter($this->calls, fn (array $call): bool => $call['path'] === $path),
        ));
    }

    private function answer(Request $request): PromiseInterface
    {
        $path = substr((string) parse_url($request->url(), PHP_URL_PATH), strlen('/api/sites/prj_1'));
        $body = $request->method() === 'POST' ? (array) $request->data() : [];
        $this->calls[] = ['path' => $path, 'body' => $body];

        if ($this->away || ($this->statusAway && $path === '/status')) {
            return Http::response('Bad gateway', 502);
        }
        if ($this->notTelema) {
            return Http::response('<html>Some other site</html>', 200);
        }
        if (! $request->hasHeader('Authorization', 'Bearer '.self::SECRET)) {
            return $this->no(401, 'Unauthorized');
        }

        return match ($path) {
            '/health' => Http::response(['ok' => true, 'project' => ['id' => 'prj_1', 'name' => 'example.com']]),
            '/tasks' => $this->search((string) parse_url($request->url(), PHP_URL_QUERY)),
            '/link' => $this->link((string) $body['externalId'], (string) $body['taskId']),
            '/link-by-title' => $this->linkByTitle((string) $body['externalId'], (string) $body['title']),
            '/status' => $this->status($body),
            '/unlink' => $this->unlink((string) $body['externalId']),
            default => $this->no(404, 'Not found'),
        };
    }

    private function search(string $query): PromiseInterface
    {
        parse_str($query, $asked);
        $search = strtolower((string) ($asked['search'] ?? ''));
        $found = [];

        foreach ($this->keywords as $id => $keyword) {
            $title = strtolower($keyword['title']);
            $match = $title === $search ? 'exact' : (str_contains($title, $search) ? 'contains' : null);

            if ($match !== null && ! (isset($asked['unlinked']) && in_array($id, $this->links, true))) {
                $found[] = ['id' => $id, 'title' => $keyword['title'], 'status' => $keyword['status'], 'match' => $match];
            }
        }
        usort($found, fn (array $a, array $b): int => ($a['match'] === 'exact' ? 0 : 1) <=> ($b['match'] === 'exact' ? 0 : 1));

        return Http::response(['success' => true, 'data' => $found]);
    }

    private function link(string $article, string $id): PromiseInterface
    {
        if (! isset($this->keywords[$id])) {
            return $this->no(404, 'Task not found in this project');
        }
        if (isset($this->links[$article]) && $this->links[$article] !== $id) {
            return $this->no(409, 'Article is already linked to another task');
        }
        if ($this->old && in_array($id, $this->links, true) && ($this->links[$article] ?? null) !== $id) {
            return $this->no(409, 'Task is already linked to another article');
        }
        $again = isset($this->links[$article]);
        $this->links[$article] = $id;

        return Http::response(['success' => true, 'data' => ['taskId' => $id] + ($again ? ['alreadyLinked' => true] : [])], $again ? 200 : 201);
    }

    private function linkByTitle(string $article, string $title): PromiseInterface
    {
        $ids = array_keys(array_filter($this->keywords, fn (array $k): bool => strcasecmp($k['title'], $title) === 0));

        return match (count($ids)) {
            0 => $this->no(404, 'No task with that title'),
            1 => $this->link($article, $ids[0]),
            default => $this->no(409, 'More than one task has that title'),
        };
    }

    /** @param  array<string, mixed>  $body */
    private function status(array $body): PromiseInterface
    {
        $id = $this->links[$body['externalId']] ?? null;

        if ($id === null) {
            return Http::response(['success' => true, 'data' => ['linked' => false]]);
        }
        $this->keywords[$id]['status'] = self::STATUS[$body['status']] ?? $this->keywords[$id]['status'];
        $author = $body['author']['name'] ?? null;
        $matched = in_array($author, $this->people, true);

        if ($matched) {
            $this->writers[$id] ??= $author;
        }

        return Http::response(['success' => true, 'data' => ['linked' => true, 'taskId' => $id, 'status' => $this->keywords[$id]['status']]
            + (isset(self::STATUS[$body['status']]) || (! $this->old && in_array($body['status'], ['TRASHED', 'DELETED'], true)) ? [] : ['ignored' => true])
            + ($author === null ? [] : ['author' => ['matched' => $matched], 'writers' => array_values(array_filter([$this->writers[$id] ?? null]))])]);
    }

    private function unlink(string $article): PromiseInterface
    {
        $was = isset($this->links[$article]);
        unset($this->links[$article]);

        return Http::response(['success' => true, 'data' => ['unlinked' => $was]]);
    }

    private function no(int $code, string $error): PromiseInterface
    {
        return Http::response(['success' => false, 'error' => $error], $code);
    }
}
