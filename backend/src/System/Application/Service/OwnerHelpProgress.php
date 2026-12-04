<?php

declare(strict_types=1);

namespace App\System\Application\Service;

use DateTimeImmutable;
use InvalidArgumentException;
use stdClass;

final class OwnerHelpProgress
{
    public function contextKey(int $publicKey, array $identity): string
    {
        return hash('sha256', json_encode([$publicKey, 'shopsbox-owner', $identity['userId'], $identity['storeId']], JSON_THROW_ON_ERROR));
    }

    public function revision(array $tour): string
    {
        return hash('sha256', json_encode(array_map(static fn (array $step): array => ['id' => $step['id'], 'selector' => $step['selector'], 'position' => $step['position']], $tour['steps']), JSON_THROW_ON_ERROR));
    }

    public function parse(string $json, string $pathname, string $contextKey, array $catalog): array
    {
        $this->require(strlen($json) <= OwnerHelpCatalog::MAX_BYTES);
        return $this->snapshot(json_decode($json, false, 16, JSON_THROW_ON_ERROR), $pathname, $contextKey, $catalog);
    }

    public function eventResponse(string $json, string $eventId, string $pathname, string $contextKey, array $catalog): array
    {
        $this->require(strlen($json) <= OwnerHelpCatalog::MAX_BYTES);
        $data = $this->fields(json_decode($json, false, 16, JSON_THROW_ON_ERROR), ['version', 'eventId', 'progress']);
        $this->require($data['version'] === 2 && $data['eventId'] === $eventId);
        return ['version' => 2, 'eventId' => $eventId, 'progress' => $this->snapshot($data['progress'], $pathname, $contextKey, $catalog)];
    }

    private function snapshot(mixed $object, string $pathname, string $contextKey, array $catalog): array
    {
        $data = $this->fields($object, ['version', 'pathname', 'contextKey', 'tours', 'articles']);
        $this->require($data['version'] === 2 && $data['pathname'] === $pathname && is_string($data['contextKey']) && hash_equals($contextKey, $data['contextKey']));
        $this->require(is_array($data['tours']) && array_is_list($data['tours']) && count($data['tours']) === count($catalog['tours']));
        $this->require(is_array($data['articles']) && array_is_list($data['articles']) && count($data['articles']) === count($catalog['articles']));
        $toursById = array_column($catalog['tours'], null, 'id');
        $articlesById = array_column($catalog['articles'], null, 'id');
        $tours = []; $articles = []; $seen = [];
        foreach ($data['tours'] as $object) {
            $row = $this->fields($object, ['id', 'revision', 'stepId', 'completed', 'stateVersion', 'updatedAt']);
            $this->require(is_int($row['id']) && isset($toursById[$row['id']]) && !isset($seen[$row['id']])); $seen[$row['id']] = true;
            $tour = $toursById[$row['id']];
            $this->require(is_string($row['revision']) && hash_equals($this->revision($tour), $row['revision']));
            $this->require($row['stepId'] === null || (is_int($row['stepId']) && in_array($row['stepId'], array_column($tour['steps'], 'id'), true)));
            $this->require(is_bool($row['completed']) && (!$row['completed'] || $row['stepId'] === $tour['steps'][count($tour['steps']) - 1]['id']));
            $this->require(is_int($row['stateVersion']) && $row['stateVersion'] >= 0 && $row['stateVersion'] <= 9007199254740991 && $this->timestamp($row['updatedAt']));
            $tours[] = $row;
        }
        $seen = [];
        foreach ($data['articles'] as $object) {
            $row = $this->fields($object, ['id', 'lastViewedAt']);
            $this->require(is_int($row['id']) && isset($articlesById[$row['id']]) && !isset($seen[$row['id']]) && $this->timestamp($row['lastViewedAt']));
            $seen[$row['id']] = true; $articles[] = $row;
        }
        return ['version' => 2, 'pathname' => $pathname, 'contextKey' => $contextKey, 'tours' => $tours, 'articles' => $articles];
    }

    private function timestamp(mixed $value): bool
    {
        if ($value === null) return true;
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?Z$/D', $value) !== 1) return false;
        try { return (new DateTimeImmutable($value))->format('Y-m-d\TH:i:s') === substr($value, 0, 19); }
        catch (\Throwable) { return false; }
    }

    private function fields(mixed $object, array $keys): array
    {
        $this->require($object instanceof stdClass);
        $data = get_object_vars($object);
        $this->require(count($data) === count($keys) && array_diff(array_keys($data), $keys) === []);
        return $data;
    }

    private function require(bool $condition): void
    {
        if (!$condition) throw new InvalidArgumentException('Invalid help progress.');
    }
}
