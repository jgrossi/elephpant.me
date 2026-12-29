<?php

declare(strict_types=1);

namespace App\Search;

use App\User;
use BatteryIncludedSdk\Dto\ProductBaseDto;

/**
 * A collector with a public herd as stored in the BatteryIncluded collection: `COLLECTOR-<id>` with the fields in
 * `_COLLECTOR`. Only what the public herd page shows anyway is exported, never the e-mail address.
 */
final class CollectorDocument extends ProductBaseDto
{
    public const string TYPE = 'COLLECTOR';

    public const string ID_PREFIX = self::TYPE.'-';

    public const string FIELD_PREFIX = '_'.self::TYPE.'.';

    public const string COLLECTING = 'yes';

    public const string NOT_COLLECTING = 'no';

    private ?string $username = null;

    private ?string $country = null;

    /** Whether the herd holds at least one elePHPant, as text because it is used as a filter. */
    private ?string $collecting = null;

    /** @var array<int, string> ids of the elePHPants the collector has more than one of, so can give away */
    private array $doubles = [];

    /** @var array<int, string> ids of the elePHPants of the catalogue the collector does not own yet */
    private array $missing = [];

    /**
     * The trading status is exported as two lists of elePHPant ids. Two collectors can trade when the doubles
     * of each hold something the other one is missing, which a search answers with one filter per list.
     *
     * @param array<int, int> $catalogueIds ids of every elePHPant there is
     */
    public static function fromUser(User $user, array $catalogueIds): self
    {
        $owned = [];
        $doubles = [];

        foreach ($user->elephpants as $elephpant) {
            $owned[] = (int) $elephpant->id;

            if ($elephpant->pivot->quantity > 1) {
                $doubles[] = (string) $elephpant->id;
            }
        }

        $document = new self((string) $user->id, self::TYPE);
        $document->username = $user->username;
        $document->country = $user->country_code;
        $document->collecting = $owned !== [] ? self::COLLECTING : self::NOT_COLLECTING;
        $document->doubles = $doubles;
        $document->missing = array_map(strval(...), array_values(array_diff($catalogueIds, $owned)));

        return $document
            ->setName($user->name)
            ->setShopUrl(route('herds.show', ['username' => $user->username]));
    }

    public static function idFor(int $userId): string
    {
        return self::ID_PREFIX.$userId;
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    public function jsonSerialize(): array
    {
        return array_merge_recursive(parent::jsonSerialize(), [
            '_'.$this->getType() => $this->filterJsonValues([
                'username'   => $this->username,
                'country'    => $this->country,
                'collecting' => $this->collecting,
                'doubles'    => $this->doubles,
                'missing'    => $this->missing,
            ]),
        ]);
    }
}
