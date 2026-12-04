<?php

declare(strict_types=1);

namespace RobinsonRyan\HeyYou\Support;

/**
 * The column type of `heyyou_parties.partyable_id`, from
 * `heyyou.partyable_key_type`.
 *
 * The parties migration builds the column from it, and the consumer relations
 * cast a correlated consumer key to it — PostgreSQL compares a column only
 * against its own type, so the two must agree.
 *
 * - `String` (the default): a varchar that holds any consumer's key — integer,
 *   uuid or otherwise.
 * - `Uuid`: a native uuid column, for an application whose every Contactable
 *   model has a uuid key. An integer key cannot be stored in it.
 */
enum PartyableKeyType: string
{
    case String = 'string';
    case Uuid = 'uuid';

    /**
     * The configured key type. An unknown value throws rather than falling
     * back, because a wrong guess only surfaces later as a failed comparison.
     */
    public static function configured(): self
    {
        $value = config('heyyou.partyable_key_type', self::String->value);

        return self::from(is_string($value) ? $value : '');
    }

    /**
     * The PostgreSQL type a consumer key is cast to for a column-to-column
     * comparison against `partyable_id`.
     */
    public function sqlType(): string
    {
        return match ($this) {
            self::String => 'varchar',
            self::Uuid => 'uuid',
        };
    }
}
