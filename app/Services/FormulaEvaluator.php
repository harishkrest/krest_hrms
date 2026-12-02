<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Safe arithmetic evaluator for salary formulas (PRD §10.4). No eval().
 *
 *   BASIC * 40 / 100
 *   MIN(BASIC * 12 / 100, 1800)
 *   ROUND(GROSS * 0.5, 0)
 *   MAX(GROSS - BASIC - HRA, 0)
 *
 * Variables are component codes calculated earlier in the structure plus
 * GROSS, CTC, MONTH_DAYS and PAID_DAYS. Unknown variables evaluate to 0
 * only when $strict is false; validate() always reports them.
 */
class FormulaEvaluator
{
    private array $tokens = [];
    private int $pos = 0;
    private array $vars = [];
    private bool $strict = true;

    private const FUNCTIONS = ['MIN', 'MAX', 'ROUND', 'FLOOR', 'CEIL', 'ABS'];

    public function evaluate(string $formula, array $vars = [], bool $strict = true): float
    {
        $this->tokens = $this->tokenize($formula);
        $this->pos = 0;
        $this->vars = array_change_key_case($vars, CASE_UPPER);
        $this->strict = $strict;

        $value = $this->parseExpression();
        if ($this->peek() !== null) {
            throw new InvalidArgumentException("Unexpected '{$this->peek()}' in formula.");
        }
        return $value;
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
        preg_match_all('/\s*(\d+(?:\.\d+)?|[A-Za-z_][A-Za-z0-9_]*|[+\-*\/(),])\s*/A', $s, $m);
        $joined = implode('', $m[0]);
        if (strlen(preg_replace('/\s+/', '', $joined)) !== strlen(preg_replace('/\s+/', '', $s))) {
            throw new InvalidArgumentException('Formula contains invalid characters.');
        }
        return $m[1];
    }

    private function peek(): ?string { return $this->tokens[$this->pos] ?? null; }
    private function next(): ?string { return $this->tokens[$this->pos++] ?? null; }

    private function expect(string $t): void
    {
        if ($this->next() !== $t) {
            throw new InvalidArgumentException("Expected '{$t}' in formula.");
        }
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
        if ($t === '(') {
            $v = $this->parseExpression();
            $this->expect(')');
            return $v;
        }
        if (is_numeric($t)) {
            return (float) $t;
        }
        if (preg_match('/^[A-Za-z_]/', $t)) {
            $name = strtoupper($t);
            if ($this->peek() === '(') {
                return $this->callFunction($name);
            }
            if (! array_key_exists($name, $this->vars)) {
                if ($this->strict) {
                    throw new InvalidArgumentException("Unknown variable '{$name}'.");
                }
                return 0.0;
            }
            return (float) $this->vars[$name];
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
            $args[] = $this->parseExpression();
            while ($this->peek() === ',') {
                $this->next();
                $args[] = $this->parseExpression();
            }
        }
        $this->expect(')');
        if (! $args) {
            throw new InvalidArgumentException("{$name}() needs at least one argument.");
        }

        return match ($name) {
            'MIN'   => min($args),
            'MAX'   => max($args),
            'ROUND' => round($args[0], (int) ($args[1] ?? 0)),
            'FLOOR' => floor($args[0]),
            'CEIL'  => ceil($args[0]),
            'ABS'   => abs($args[0]),
        };
    }
}
