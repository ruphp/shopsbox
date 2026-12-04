<?php

declare(strict_types=1);

namespace App\System\Infrastructure;

use App\System\Application\Service\OwnerHelpCatalog;
use App\System\Application\Service\OwnerHelpPages;
use RuntimeException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class SiteWidgetHelpCatalog
{
    public function __construct(private HttpClientInterface $httpClient, private OwnerHelpPages $pages, private OwnerHelpCatalog $catalog)
    {
    }

    public function fetch(string $pathname): array
    {
        if (!$this->pages->enabled() || !isset(OwnerHelpPages::TARGETS[$pathname])) throw new RuntimeException('Справка недоступна.');
        $response = null;
        try {
            $response = $this->httpClient->request('GET', 'https://sitewidget.ru/api/help/catalog', [
                'query' => ['publicKey' => $this->pages->publicKey(), 'pathname' => $pathname],
                'headers' => ['Accept' => 'application/json', 'User-Agent' => 'ShopsBox-Help/1.0'],
                'max_redirects' => 0, 'timeout' => 2.0, 'max_duration' => 4.0, 'buffer' => false,
            ]);
            if ($response->getStatusCode() !== 200) throw new RuntimeException('Help unavailable.');
            $body = '';
            foreach ($this->httpClient->stream($response, 2.0) as $chunk) {
                if ($chunk->isTimeout()) throw new RuntimeException('Help timeout.');
                $body .= $chunk->getContent();
                if (strlen($body) > OwnerHelpCatalog::MAX_BYTES) throw new RuntimeException('Help too large.');
            }
            return $this->catalog->parse($body, $pathname);
        } catch (\Throwable) {
            throw new RuntimeException('Справка временно недоступна. Попробуйте ещё раз.');
        } finally {
            $response?->cancel();
        }
    }
}
