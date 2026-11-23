<?php

namespace FstUcc\Backend\Core;

class Validator
{
    private array $errors = [];

    public function required(
        string $field,
        mixed $value,
        string $label
    ): self {
        if (
            $value === null ||
            $value === false ||
            (is_string($value) && trim($value) === '') ||
            (is_array($value) && empty($value))
        ) {
            $this->errors[$field][] =
                "Le champ {$label} est obligatoire.";
        }

        return $this;
    }

    public function email(
        string $field,
        mixed $value,
        string $label = 'Adresse e-mail'
    ): self {
        if ($value === null || $value === '') {
            return $this;
        }

        if (
            !is_string($value) ||
            !filter_var(trim($value), FILTER_VALIDATE_EMAIL)
        ) {
            $this->errors[$field][] =
                "Le champ {$label} doit être une adresse e-mail valide.";
        }

        return $this;
    }

    public function minLength(
        string $field,
        mixed $value,
        int $min,
        string $label
    ): self {
        if (!is_string($value)) {
            $this->errors[$field][] =
                "Le champ {$label} doit être une chaîne de caractères.";

            return $this;
        }

        if (mb_strlen($value, 'UTF-8') < $min) {
            $this->errors[$field][] =
                "Le champ {$label} doit contenir au moins {$min} caractères.";
        }

        return $this;
    }

    public function maxLength(
        string $field,
        mixed $value,
        int $max,
        string $label
    ): self {
        if (!is_string($value)) {
            $this->errors[$field][] =
                "Le champ {$label} doit être une chaîne de caractères.";

            return $this;
        }

        if (mb_strlen($value, 'UTF-8') > $max) {
            $this->errors[$field][] =
                "Le champ {$label} ne doit pas dépasser {$max} caractères.";
        }

        return $this;
    }

    public function strongPassword(
        string $field,
        mixed $value,
        string $label = 'Mot de passe'
    ): self {
        if (!is_string($value)) {
            $this->errors[$field][] =
                "Le {$label} doit être une chaîne de caractères.";

            return $this;
        }

        if (strlen($value) < 8) {
            $this->errors[$field][] =
                "Le {$label} doit contenir au moins 8 caractères.";
        }

        if (!preg_match('/[a-z]/', $value)) {
            $this->errors[$field][] =
                "Le {$label} doit contenir une lettre minuscule.";
        }

        if (!preg_match('/[A-Z]/', $value)) {
            $this->errors[$field][] =
                "Le {$label} doit contenir une lettre majuscule.";
        }

        if (!preg_match('/[0-9]/', $value)) {
            $this->errors[$field][] =
                "Le {$label} doit contenir au moins un chiffre.";
        }

        if (!preg_match('/[^a-zA-Z0-9]/', $value)) {
            $this->errors[$field][] =
                "Le {$label} doit contenir un caractère spécial.";
        }

        return $this;
    }

    public function isValid(): bool
    {
        return empty($this->errors);
    }

    public function getErrors(): array
    {
        return $this->errors;
    }
}