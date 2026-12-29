<?php

declare(strict_types=1);

namespace App\Search;

use App\Elephpant;
use BatteryIncludedSdk\Dto\ProductBaseDto;

/**
 * An elePHPant as it is stored in the BatteryIncluded collection: `ELEPHPANT-<id>` with its fields in `_ELEPHPANT`.
 */
final class ElephpantDocument extends ProductBaseDto
{
    public const string TYPE = 'ELEPHPANT';

    public const string ID_PREFIX = self::TYPE.'-';

    public const string FIELD_PREFIX = '_'.self::TYPE.'.';

    private ?string $sponsor = null;

    /** A string, because BatteryIncluded only searches text fields and the year is a search field. */
    private ?string $year = null;

    private ?string $color = null;

    private ?string $format = null;

    public static function fromElephpant(Elephpant $elephpant): self
    {
        $document = new self((string) $elephpant->id, self::TYPE);
        $document->sponsor = $elephpant->sponsor;
        $document->year = (string) $elephpant->year;
        $document->color = $elephpant->color;
        $document->format = $elephpant->format->value;

        return $document
            ->setName($elephpant->name)
            ->setDescription($elephpant->description)
            ->setImageUrl($elephpant->image ? asset('storage/elephpants/'.$elephpant->image) : null)
            ->setShopUrl(route('elephpants.index').'#elephpant-'.$elephpant->id);
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    public function jsonSerialize(): array
    {
        return array_merge_recursive(parent::jsonSerialize(), [
            '_'.$this->getType() => $this->filterJsonValues([
                'sponsor' => $this->sponsor,
                'year'    => $this->year,
                'color'   => $this->color,
                'format'  => $this->format,
            ]),
        ]);
    }
}
