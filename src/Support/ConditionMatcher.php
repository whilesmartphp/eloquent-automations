<?php

namespace Whilesmart\Automations\Support;

use Illuminate\Support\Arr;
use Whilesmart\Automations\Enums\ConditionOperator;

/**
 * Evaluates a rule's condition clauses against a fired event payload. All
 * clauses must pass (AND). An empty clause set matches every payload, so a
 * rule with no conditions fires on every event of its trigger.
 */
class ConditionMatcher
{
    /**
     * @param  array<int, array<string, mixed>>  $conditions  Each clause: ['field' => ..., 'operator' => ..., 'value' => ...].
     * @param  array<string, mixed>  $payload
     */
    public function matches(array $conditions, array $payload): bool
    {
        foreach ($conditions as $clause) {
            if (! $this->clauseMatches($clause, $payload)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $clause
     * @param  array<string, mixed>  $payload
     */
    private function clauseMatches(array $clause, array $payload): bool
    {
        $field = $clause['field'] ?? null;

        if (! is_string($field) || $field === '') {
            return false;
        }

        $operator = ConditionOperator::tryFrom((string) ($clause['operator'] ?? 'eq'));

        if ($operator === null) {
            return false;
        }

        $actual = Arr::get($payload, $field);
        $expected = $clause['value'] ?? null;

        return match ($operator) {
            ConditionOperator::Equals => $actual == $expected,
            ConditionOperator::NotEquals => $actual != $expected,
            ConditionOperator::GreaterThan => $this->isNumeric($actual, $expected) && $actual > $expected,
            ConditionOperator::GreaterThanOrEqual => $this->isNumeric($actual, $expected) && $actual >= $expected,
            ConditionOperator::LessThan => $this->isNumeric($actual, $expected) && $actual < $expected,
            ConditionOperator::LessThanOrEqual => $this->isNumeric($actual, $expected) && $actual <= $expected,
            ConditionOperator::In => in_array($actual, (array) $expected, false),
            ConditionOperator::NotIn => ! in_array($actual, (array) $expected, false),
            ConditionOperator::Contains => $this->contains($actual, $expected),
            ConditionOperator::Exists => (bool) $expected === ($actual !== null),
        };
    }

    private function isNumeric(mixed $actual, mixed $expected): bool
    {
        return is_numeric($actual) && is_numeric($expected);
    }

    private function contains(mixed $actual, mixed $expected): bool
    {
        if (is_array($actual)) {
            return in_array($expected, $actual, false);
        }

        if (is_string($actual) && (is_string($expected) || is_numeric($expected))) {
            return str_contains($actual, (string) $expected);
        }

        return false;
    }
}
