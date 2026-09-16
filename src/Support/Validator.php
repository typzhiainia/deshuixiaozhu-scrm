<?php

namespace App\Support;

/**
 * 简单表单校验器
 */
class Validator
{
    private array $data;
    private array $errors = [];

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    public static function make(array $data): self
    {
        return new self($data);
    }

    private function value(string $field)
    {
        return $this->data[$field] ?? null;
    }

    public function required(string $field, string $label): self
    {
        $value = $this->value($field);
        if ($value === null || (is_string($value) && trim($value) === '')) {
            $this->errors[$field] = $label . '不能为空';
        }
        return $this;
    }

    public function in(string $field, string $label, array $allowed): self
    {
        $value = $this->value($field);
        if ($value === null || $value === '') {
            return $this;
        }
        if (!in_array((string) $value, array_map('strval', $allowed), true)) {
            $this->errors[$field] = $label . '取值不合法';
        }
        return $this;
    }

    public function length(string $field, string $label, int $min, int $max): self
    {
        $value = (string) ($this->value($field) ?? '');
        if ($value === '') {
            return $this;
        }
        $len = mb_strlen($value, 'UTF-8');
        if ($len < $min || $len > $max) {
            $this->errors[$field] = sprintf('%s长度需在 %d~%d 个字符之间', $label, $min, $max);
        }
        return $this;
    }

    public function email(string $field, string $label): self
    {
        $value = (string) ($this->value($field) ?? '');
        if ($value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $this->errors[$field] = $label . '格式不正确';
        }
        return $this;
    }

    public function phone(string $field, string $label): self
    {
        $value = (string) ($this->value($field) ?? '');
        if ($value !== '' && !preg_match('/^[0-9+\-\s()]{6,20}$/', $value)) {
            $this->errors[$field] = $label . '格式不正确';
        }
        return $this;
    }

    public function username(string $field, string $label): self
    {
        $value = (string) ($this->value($field) ?? '');
        if ($value !== '' && !preg_match('/^[A-Za-z0-9_]{3,20}$/', $value)) {
            $this->errors[$field] = $label . '需为 3~20 位字母、数字或下划线';
        }
        return $this;
    }

    public function confirmed(string $field, string $label): self
    {
        if (($this->value($field) ?? '') !== ($this->value($field . '_confirmation') ?? '')) {
            $this->errors[$field] = $label . '两次输入不一致';
        }
        return $this;
    }

    public function fails(): bool
    {
        return $this->errors !== [];
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function firstError(): string
    {
        return $this->errors ? (string) reset($this->errors) : '';
    }
}
