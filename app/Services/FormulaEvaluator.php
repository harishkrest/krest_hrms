<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Safe expression evaluator for salary formulas and applicability
 * conditions (PRD §10.4). No eval().
 *
 *   BASIC * 40 / 100
 *   MIN(BASIC * 12 / 100, 1800)
 *   IF(GROSS <= 21000, GROSS * 0.75 / 100, 0)
 *   GROSS <= 21000 AND PAID_DAYS > 0          (condition)
 *
 * Operators: + - * /  < <= > >= = == != <>  AND OR NOT (also && || !)
 * Functions: MIN MAX ROUND FLOOR CEIL ABS IF
 * Variables are component codes calculated earlier plus GROSS, CTC,
 * MONTH_DAYS, PAID_DAYS, LOP_DAYS, OT_HOURS, LATE_MARKS, SERVICE_YEARS ...
 * Unknown variables evaluate to 0 when $strict is false; validate() reports them.
 */
class FormulaEvaluator
{
    private array $tokens = [];
    private int $pos = 0;
    private array $vars = [];
    private bool $strict = true;

    private const FUNCTIONS = ['MIN', 'MAX', 'ROUND', 'FLOOR', 'CEIL', 'ABS', 'IF'];
    private const KEYWORDS = ['AND', 'OR', 'NOT'];

    public function evaluate(string $formula, array $vars = [], bool $strict = true): float
    {
        $this->tokens = $this->tokenize($formula);
        $this->pos = 0;
        $this->vars = array_change_key_case($vars, CASE_UPPER);
        $this->strict = $strict;

        if (! $this->tokens) {
            throw new InvalidArgumentException('Formula is empty.');
        }
        $value = $this->parseOr();
        if ($this->peek() !== null) {
            throw new InvalidArgumentException("Unexpected '{$this->peek()}' in formula.");
        }
        return $value;
    }

    /** Applicability condition: blank = always true. */
    public function test(?string $condition, array $vars = []): bool
    {
        if ($condition === null || trim($condition) === '') return true;
        return $this->evaluate($condition, $vars, false) != 0.0;
    }

    /** @return string|null error message, null when valid */
    public function validate(string $formula, array $knownVars): ?string
    {
        try {
            $this->evaluate($formula, array_fill_keys(array_map('strtoupper', $knownVars), 1.0), true);
            return null;
        } catch (InvalidArgumentException $e) {
            return $e->getMessage();
        }
    }

    private function tokenize(string $s): array
    {
        $re = '/\s*(\d+(?:\.\d+)?|[A-Za-z_][A-Za-z0-9_]*|<=|>=|==|!=|<>|&&|\|\||[+\-*\/(),<>=!])\s*/A';
        preg_match_all($re, $s, $m);
        if (strlen(preg_replace('/\s+/', '', implode('', $m[0]))) !== strlen(preg_replace('/\s+/', '', $s))) {
            throw new InvalidArgumentException('Formula contains invalid characters.');
        }
        return array_map(fn ($t) => preg_match('/^[A-Za-z_]/', $t) ? strtoupper($t) : $t, $m[1]);
    }

    private function peek(): ?string { return $this->tokens[$this->pos] ?? null; }
    private function next(): ?string { return $this->tokens[$this->pos++] ?? null; }

    private function expect(string $t): void
    {
        if ($this->next() !== $t) {
            throw new InvalidArgumentException("Expected '{$t}' in formula.");
        }
    }

    private function parseOr(): float
    {
        $v = $this->parseAnd();
        while (in_array($this->peek(), ['OR', '||'], true)) {
            $this->next();
            $r = $this->parseAnd();
            $v = ($v != 0.0 || $r != 0.0) ? 1.0 : 0.0;
        }
        return $v;
    }

    private function parseAnd(): float
    {
        $v = $this->parseCompare();
        while (in_array($this->peek(), ['AND', '&&'], true)) {
            $this->next();
            $r = $this->parseCompare();
            $v = ($v != 0.0 && $r != 0.0) ? 1.0 : 0.0;
        }
        return $v;
    }

    private function parseCompare(): float
    {
        $v = $this->parseExpression();
        $op = $this->peek();
        if (in_array($op, ['<', '<=', '>', '>=', '=', '==', '!=', '<>'], true)) {
            $this->next();
            $r = $this->parseExpression();
            $eq = abs($v - $r) < 0.000001;
            $v = match ($op) {
                '<' => $v < $r && ! $eq, '<=' => $v < $r || $eq, '>' => $v > $r && ! $eq, '>=' => $v > $r || $eq,
                '=', '==' => $eq, default => ! $eq,
            } ? 1.0 : 0.0;
        }
        return $v;
    }

    private function parseExpression(): float
    {
        $v = $this->parseTerm();
        while (in_array($this->peek(), ['+', '-'], true)) {
            $op = $this->next();
            $r = $this->parseTerm();
            $v = $op === '+' ? $v + $r : $v - $r;
        }
        return $v;
    }

    private function parseTerm(): float
    {
        $v = $this->parseFactor();
        while (in_array($this->peek(), ['*', '/'], true)) {
            $op = $this->next();
            $r = $this->parseFactor();
            $v = $op === '*' ? $v * $r : ($r == 0.0 ? 0.0 : $v / $r);
        }
        return $v;
    }

    private function parseFactor(): float
    {
        $t = $this->next();
        if ($t === null) {
            throw new InvalidArgumentException('Formula ended unexpectedly.');
        }
        if ($t === '-') return -$this->parseFactor();
        if ($t === '+') return $this->parseFactor();
        if ($t === 'NOT' || $t === '!') return $this->parseFactor() == 0.0 ? 1.0 : 0.0;
        if ($t === '(') {
            $v = $this->parseOr();
            $this->expect(')');
            return $v;
        }
        if (is_numeric($t)) {
            return (float) $t;
        }
        if (preg_match('/^[A-Z_]/', $t) && ! in_array($t, self::KEYWORDS, true)) {
            if ($this->peek() === '(') {
                return $this->callFunction($t);
            }
            if (! array_key_exists($t, $this->vars)) {
                if ($this->strict) {
                    throw new InvalidArgumentException("Unknown variable '{$t}'.");
                }
                return 0.0;
            }
            return (float) $this->vars[$t];
        }
        throw new InvalidArgumentException("Unexpected '{$t}' in formula.");
    }

    private function callFunction(string $name): float
    {
        if (! in_array($name, self::FUNCTIONS, true)) {
            throw new InvalidArgumentException("Unknown function '{$name}'.");
        }
        $this->expect('(');
        $args = [];
        if ($this->peek() !== ')') {
            $args[] = $this->parseOr();
            while ($this->peek() === ',') {
                $this->next();
                $args[] = $this->parseOr();
            }
        }
        $this->expect(')');
        if (! $args) {
            throw new InvalidArgumentException("{$name}() needs at least one argument.");
        }
        if ($name === 'IF' && count($args) !== 3) {
            throw new InvalidArgumentException('IF() needs 3 arguments: IF(condition, value_if_true, value_if_false).');
        }

        return match ($name) {
            'MIN' => min($args),
            'MAX' => max($args),
            'ROUND' => round($args[0], (int) ($args[1] ?? 0)),
            'FLOOR' => floor($args[0]),
            'CEIL' => ceil($args[0]),
            'ABS' => abs($args[0]),
            'IF' => $args[0] != 0.0 ? $args[1] : $args[2],
        };
    }
}
