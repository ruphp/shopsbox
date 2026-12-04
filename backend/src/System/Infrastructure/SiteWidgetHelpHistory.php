<?php

declare(strict_types=1);

namespace App\System\Infrastructure;

use App\System\Application\Service\OwnerHelpCatalog;
use App\System\Application\Service\OwnerHelpPages;
use App\System\Application\Service\OwnerHelpProgress;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class SiteWidgetHelpHistory
{
    public function __construct(private HttpClientInterface $httpClient, private OwnerHelpPages $pages, private OwnerHelpProgress $progress, private SiteWidgetHelpCatalog $catalog, private string $tokenFile)
    {
    }

    public function read(string $pathname, array $identity): array
    {
        $token = $this->token();
        $context = $this->context($pathname, $identity);
        $catalog = $this->catalog->fetch($pathname);
        $json = $this->post('/api/help/progress-read', $context, $token);
        try { return $this->progress->parse($json, $pathname, $this->progress->contextKey($this->pages->publicKey(), $identity), $catalog); }
        catch (\Throwable) { throw new OwnerHelpHistoryFailure(); }
    }

    public function record(array $event, array $identity): array
    {
        $token = $this->token();
        $context = $this->context($event['pathname'], $identity);
        $catalog = $this->catalog->fetch($event['pathname']);
        $objects = array_column($event['event'] === 'article_opened' ? $catalog['articles'] : $catalog['tours'], null, 'id');
        $object = $objects[$event['objectId']] ?? null;
        if ($object === null) throw new InvalidArgumentException('Unknown help object.');
        if ($event['event'] !== 'article_opened') {
            $steps = array_column($object['steps'], 'id');
            if (!hash_equals($this->progress->revision($object), $event['revision']) || !in_array($event['stepId'], $steps, true)) throw new OwnerHelpHistoryFailure(409);
            if ((in_array($event['event'], ['tour_started', 'tour_restarted'], true) && $event['stepId'] !== $steps[0]) || ($event['event'] === 'tour_completed' && $event['stepId'] !== $steps[count($steps) - 1])) throw new InvalidArgumentException('Invalid help step.');
        }
        $payload = $event; unset($payload['version'], $payload['pathname']);
        $json = $this->post('/api/help/event', $context + ['event' => $payload], $token);
        try { return $this->progress->eventResponse($json, $event['eventId'], $event['pathname'], $this->progress->contextKey($this->pages->publicKey(), $identity), $catalog); }
        catch (\Throwable) { throw new OwnerHelpHistoryFailure(); }
    }

    private function context(string $pathname, array $identity): array
    {
        if (!$this->pages->historyEnabled() || !isset(OwnerHelpPages::TARGETS[$pathname]) || array_keys($identity) !== ['userId', 'storeId']) throw new OwnerHelpHistoryFailure();
        foreach ($identity as $id) if (!is_string($id) || !Uuid::isValid($id) || Uuid::fromString($id)->toRfc4122() !== $id) throw new OwnerHelpHistoryFailure();
        return ['publicKey' => $this->pages->publicKey(), 'profile' => 'shopsbox-owner', 'pathname' => $pathname, 'userId' => $identity['userId'], 'storeId' => $identity['storeId']];
    }

    private function token(): string
    {
        if (!is_file($this->tokenFile) || is_link($this->tokenFile) || !is_readable($this->tokenFile) || filesize($this->tokenFile) > 512) throw new OwnerHelpHistoryFailure();
        $token = trim((string) @file_get_contents($this->tokenFile));
        if (preg_match('/^[A-Za-z0-9._~+\/-]{32,256}={0,2}$/D', $token) !== 1) throw new OwnerHelpHistoryFailure();
        return $token;
    }

    private function post(string $endpoint, array $body, string $token): string
    {
        $response = null;
        try {
            $response = $this->httpClient->request('POST', 'https://sitewidget.ru'.$endpoint, [
                'headers' => ['Accept' => 'application/json', 'Authorization' => 'Bearer '.$token, 'User-Agent' => 'ShopsBox-Help/1.0'],
                'json' => $body, 'max_redirects' => 0, 'timeout' => 2.0, 'max_duration' => 4.0, 'buffer' => false,
            ]);
            $status = $response->getStatusCode();
            if ($status !== 200) throw new OwnerHelpHistoryFailure(in_array($status, [400, 404, 409], true) ? $status : 503);
            $json = '';
            foreach ($this->httpClient->stream($response, 2.0) as $chunk) {
                if ($chunk->isTimeout()) throw new OwnerHelpHistoryFailure();
                $json .= $chunk->getContent();
                if (strlen($json) > OwnerHelpCatalog::MAX_BYTES) throw new OwnerHelpHistoryFailure();
            }
            return $json;
        } catch (OwnerHelpHistoryFailure $failure) { throw $failure; }
        catch (\Throwable) { throw new OwnerHelpHistoryFailure(); }
        finally { $response?->cancel(); }
    }
}
