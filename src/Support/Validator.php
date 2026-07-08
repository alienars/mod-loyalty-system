<?php

namespace LoyaltySystem\Support;

/**
 * Minimal request-payload validator. Collects errors keyed by field;
 * controllers decide how to surface them (flash, inline, etc.).
 */
class Validator
{
    /** @var array<string,mixed> */
    private $data;
    /** @var array<string,string> */
    private $errors = [];

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public function required($field, $label = null)
    {
        $label = $label ?: $field;
        $value = $this->value($field);
        if ($value === null || trim((string) $value) === '') {
            $this->fail($field, "{$label} is required.");
        }
        return $this;
    }

    public function maxLength($field, $max, $label = null)
    {
        $label = $label ?: $field;
        $value = $this->value($field);
        if ($value !== null && mb_strlen((string) $value) > $max) {
            $this->fail($field, "{$label} must be {$max} characters or fewer.");
        }
        return $this;
    }

    public function integer($field, $label = null)
    {
        $label = $label ?: $field;
        $value = $this->value($field);
        if ($value === null || $value === '') {
            return $this;
        }
        if (!is_numeric($value) || (int) $value != $value) {
            $this->fail($field, "{$label} must be an integer.");
        }
        return $this;
    }

    public function numeric($field, $label = null)
    {
        $label = $label ?: $field;
        $value = $this->value($field);
        if ($value === null || $value === '') {
            return $this;
        }
        if (!is_numeric($value)) {
            $this->fail($field, "{$label} must be numeric.");
        }
        return $this;
    }

    public function min($field, $min, $label = null)
    {
        $label = $label ?: $field;
        $value = $this->value($field);
        if ($value !== null && $value !== '' && is_numeric($value) && (float) $value < $min) {
            $this->fail($field, "{$label} must be at least {$min}.");
        }
        return $this;
    }

    public function max($field, $max, $label = null)
    {
        $label = $label ?: $field;
        $value = $this->value($field);
        if ($value !== null && $value !== '' && is_numeric($value) && (float) $value > $max) {
            $this->fail($field, "{$label} must be at most {$max}.");
        }
        return $this;
    }

    public function between($field, $min, $max, $label = null)
    {
        return $this->min($field, $min, $label)->max($field, $max, $label);
    }

    public function regex($field, $pattern, $message, $label = null)
    {
        $value = $this->value($field);
        if ($value !== null && $value !== '' && !preg_match($pattern, (string) $value)) {
            $this->fail($field, $message);
        }
        return $this;
    }

    public function fails()
    {
        return !empty($this->errors);
    }

    public function passes()
    {
        return empty($this->errors);
    }

    public function errors()
    {
        return $this->errors;
    }

    public function firstError()
    {
        return $this->fails() ? reset($this->errors) : null;
    }

    public function value($field)
    {
        return array_key_exists($field, $this->data) ? $this->data[$field] : null;
    }

    private function fail($field, $message)
    {
        if (!isset($this->errors[$field])) {
            $this->errors[$field] = $message;
        }
    }
}
