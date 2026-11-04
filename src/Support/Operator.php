<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Support;

/**
 * Comparison types of the Firmao filter syntax field(operator)=value.
 *
 * Not every field supports every operator; the ordering operators work
 * with numbers and dates only. "contains", "notContains", "in" and "notin"
 * accept several values separated by semicolons.
 */
enum Operator: string
{
    case Contains = 'contains';
    case NotContains = 'notContains';
    case Eq = 'eq';
    case Ne = 'ne';
    case In = 'in';
    case NotIn = 'notin';
    case Gt = 'gt';
    case NotGt = 'ngt';
    case Ge = 'ge';
    case NotGe = 'nge';
    case Lt = 'lt';
    case NotLt = 'nlt';
    case Le = 'le';
    case NotLe = 'nle';

    /**
     * Resolves an operator from its API name or a familiar symbol (=, !=, <>, >, >=, <, <=).
     */
    public static function parse(self|string $operator): self
    {
        if ($operator instanceof self) {
            return $operator;
        }

        return match ($operator) {
            '=', '==' => self::Eq,
            '!=', '<>' => self::Ne,
            '>' => self::Gt,
            '>=' => self::Ge,
            '<' => self::Lt,
            '<=' => self::Le,
            'notIn', 'notin' => self::NotIn,
            'notcontains', 'notContains' => self::NotContains,
            default => self::from($operator),
        };
    }
}
