<?php

namespace App\Service;

use PDO;

class Validator
{
    private array $data;
    private array $errors = [];
    private ?PDO $db;

    public function __construct(array $data, ?PDO $db = null)
    {
        $this->data = $data;
        $this->db = $db;
    }

    public function required(string $field, string $label): self
    {
        $value = $this->data[$field] ?? null;

        if ($value === null || trim((string) $value) === '') {
            $this->addError($field, "$label est obligatoire.");
        }

        return $this;
    }

    public function min(string $field, int $length, string $label): self
    {
        $value = trim((string) ($this->data[$field] ?? ''));

        if ($value !== '' && mb_strlen($value) < $length) {
            $this->addError(
                $field,
                "$label doit contenir au moins $length caractères."
            );
        }

        return $this;
    }

    public function max(string $field, int $length, string $label): self
    {
        $value = trim((string) ($this->data[$field] ?? ''));

        if ($value !== '' && mb_strlen($value) > $length) {
            $this->addError(
                $field,
                "$label ne doit pas dépasser $length caractères."
            );
        }

        return $this;
    }

    public function email(string $field, string $label): self
    {
        $value = trim((string) ($this->data[$field] ?? ''));

        if ($value !== '' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
            $this->addError($field, "$label doit être une adresse email valide.");
        }

        return $this;
    }

    public function same(string $field, string $otherField, string $label): self
    {
        $value = (string) ($this->data[$field] ?? '');
        $otherValue = (string) ($this->data[$otherField] ?? '');

        if ($value !== '' && $value !== $otherValue) {
            $this->addError($field, "$label ne correspond pas.");
        }

        return $this;
    }

    public function unique(
        string $table,
        string $column,
        string $field,
        string $label,
        ?int $ignoreId = null
    ): self {
        if ($this->db === null) {
            throw new \RuntimeException('PDO est requis pour la règle unique().');
        }

        $value = trim((string) ($this->data[$field] ?? ''));

        if ($value === '') {
            return $this;
        }

        // Sécurisation basique des identifiants SQL (table / colonne)
        $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        $safeColumn = preg_replace('/[^a-zA-Z0-9_]/', '', $column);

        $sql = "SELECT 1 FROM `{$safeTable}` WHERE `{$safeColumn}` = :value";
        $params = ['value' => $value];

        if ($ignoreId !== null) {
            $sql .= " AND id != :id";
            $params['id'] = $ignoreId;
        }

        $sql .= " LIMIT 1";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        if ($stmt->fetchColumn() !== false) {
            $this->addError($field, "$label est déjà utilisé.");
        }

        return $this;
    }

    public function numeric(string $field, string $label): self
    {
        $value = $this->data[$field] ?? null;

        if ($value !== null && $value !== '' && !is_numeric($value)) {
            $this->addError($field, "$label doit être numérique.");
        }

        return $this;
    }

    public function minValue(string $field, float $minimum, string $label): self
    {
        $value = $this->data[$field] ?? null;

        if (
            $value !== null &&
            $value !== '' &&
            is_numeric($value) &&
            (float) $value < $minimum
        ) {
            $this->addError($field, "$label doit être supérieur ou égal à $minimum.");
        }

        return $this;
    }

    public function maxValue(string $field, float $maximum, string $label): self
    {
        $value = $this->data[$field] ?? null;

        if (
            $value !== null &&
            $value !== '' &&
            is_numeric($value) &&
            (float) $value > $maximum
        ) {
            $this->addError($field, "$label doit être inférieur ou égal à $maximum.");
        }

        return $this;
    }

    private function addError(string $field, string $message): void
    {
        $this->errors[$field][] = $message;
    }

    public function fails(): bool
    {
        return !empty($this->errors);
    }

    public function passes(): bool
    {
        return empty($this->errors);
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function data(): array
    {
        return $this->data;
    }
}