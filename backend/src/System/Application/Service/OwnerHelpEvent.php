<?php

declare(strict_types=1);

namespace App\System\Application\Service;

use InvalidArgumentException;
use stdClass;
use Symfony\Component\Uid\Uuid;

final class OwnerHelpEvent
{
    public function parse(string $json): array
    {
        $this->require(strlen($json) <= 4096);
        $object = json_decode($json, false, 8, JSON_THROW_ON_ERROR);
        $this->require($object instanceof stdClass);
        $data = get_object_vars($object);
        $keys = ['version', 'pathname', 'eventId', 'event', 'objectId', 'stepId', 'revision', 'expectedStateVersion'];
        $this->require(count($data) === count($keys) && array_diff(array_keys($data), $keys) === []);
        $this->require($data['version'] === 2 && is_string($data['pathname']) && isset(OwnerHelpPages::TARGETS[$data['pathname']]));
        $this->require(is_string($data['eventId']) && Uuid::isValid($data['eventId']) && $data['eventId'] === Uuid::fromString($data['eventId'])->toRfc4122());
        $this->require(in_array($data['event'], ['tour_started', 'tour_step_viewed', 'tour_completed', 'tour_restarted', 'article_opened'], true));
        $this->require(is_int($data['objectId']) && $data['objectId'] > 0 && $data['objectId'] <= 9007199254740991);
        if ($data['event'] === 'article_opened') {
            $this->require($data['stepId'] === null && $data['revision'] === null && $data['expectedStateVersion'] === null);
        } else {
            $this->require(is_int($data['stepId']) && $data['stepId'] > 0 && $data['stepId'] <= 9007199254740991);
            $this->require(is_string($data['revision']) && preg_match('/^[a-f0-9]{64}$/D', $data['revision']) === 1);
            $this->require(is_int($data['expectedStateVersion']) && $data['expectedStateVersion'] >= 0 && $data['expectedStateVersion'] <= 9007199254740991);
        }
        return $data;
    }

    private function require(bool $condition): void
    {
        if (!$condition) throw new InvalidArgumentException('Invalid help event.');
    }
}
