<?php

declare(strict_types=1);

namespace App\Queries;

final class TradingUsersQueryOption
{
    public $lackElephpantId;

    public $withSpareElephpantId;

    public $targetUserId;

    /** Counts only the traders whose herd is public (true) or private (false); every trader when null. */
    public ?bool $withPublicHerd = null;

    /** Keeps traders whose name or username contains this text, or who can give one of $searchElephpantIds. */
    public ?string $search = null;

    /** @var array<int, int> collectors the search service matched by name, in addition to the plain text match */
    public array $searchUserIds = [];

    /** @var array<int, int> elePHPants matching the search text */
    public array $searchElephpantIds = [];
}
