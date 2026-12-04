<?php

declare(strict_types=1);

namespace RobinsonRyan\HeyYou\Relations\Concerns;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Expression as QueryExpression;
use RobinsonRyan\HeyYou\Support\PartyableKeyType;

/**
 * Shared coercion for relations that compare a consumer's primary key against
 * `heyyou_parties.partyable_id`.
 *
 * That column's type is `heyyou.partyable_key_type` (see PartyableKeyType): a
 * varchar by default, because the morph has to hold any consumer's key shape,
 * or a native uuid for an application whose every Contactable model is
 * uuid-keyed. PostgreSQL is strict about the comparison: there is no implicit
 * cast from `bigint` to varchar, none from `uuid` to varchar, and none from
 * varchar to `uuid`, so a mismatched `partyable_id = <consumer key>` fails
 * outright with SQLSTATE[42883] ("operator does not exist").
 *
 * Bound values need no help from this trait: pdo_pgsql sends a binding as
 * untyped text, which PostgreSQL resolves against the column's own type. What the
 * relations do have to guarantee is that the value stays *bound* — Eloquent
 * otherwise optimises an eager load on an integer key into `whereIntegerInRaw`,
 * inlining bare integers into the SQL past the binding layer. Each relation
 * overrides `whereInMethod()` to keep the ordinary bound `whereIn`.
 *
 * That leaves the case this trait exists for: **correlated columns** — the
 * `whereColumn` of a `has()` / `whereHas()` existence query, where both sides
 * are columns and there is no binding for PostgreSQL to coerce. Here the
 * consumer's column is wrapped in a cast to `partyable_id`'s configured type.
 *
 * The cast is unconditional, and it follows configuration rather than the
 * consumer's `getKeyType()`: Eloquent reports `'string'` for a native
 * PostgreSQL `uuid` column just as it does for a `varchar` one, so the model
 * cannot say which cast PostgreSQL needs. The cast sits on the outer,
 * correlated side of the subquery, where it is a per-row scalar; the index that
 * carries the lookup is the one on `heyyou_parties (partyable_type,
 * partyable_id)`, which stays usable because `partyable_id` itself is never
 * cast. (The trait keeps its name from when the cast was always to text.)
 */
trait CoercesConsumerKeyToText
{
    /**
     * A consumer's qualified key column, cast to `partyable_id`'s configured
     * type for a column-to-column comparison against it.
     */
    protected function consumerKeyAsText(Model $consumer, string $qualifiedColumn): Expression
    {
        $column = $consumer->getConnection()->getQueryGrammar()->wrap($qualifiedColumn);

        // The wrapped value is the consumer's own table and key name, never user
        // input, so there is nothing here for a caller to inject through.
        // @phpstan-ignore argument.type
        return new QueryExpression('cast('.$column.' as '.PartyableKeyType::configured()->sqlType().')');
    }
}
