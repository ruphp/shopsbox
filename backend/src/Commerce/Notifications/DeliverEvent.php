<?php
declare(strict_types=1);
namespace App\Commerce\Notifications;
final readonly class DeliverEvent { public function __construct(public string $id) {} }
