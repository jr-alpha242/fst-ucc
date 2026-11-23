<?php

namespace FstUcc\Backend\Modules\Iam\Validators;

use FstUcc\Backend\Core\Validator;

class AuthValidator
{
    private Validator $validator;

    public function __construct()
    {
        $this->validator = new Validator();
    }

    public function validateLogin(array $data): bool
    {
        $this->validator = new Validator();

        $identifiant = $data['identifiant_connexion'] ?? null;
        $password = $data['password'] ?? null;

        $this->validator->required(
            'identifiant_connexion',
            $identifiant,
            'Identifiant de connexion'
        );

        if ($identifiant !== null && $identifiant !== '') {
            $this->validator->minLength(
                'identifiant_connexion',
                $identifiant,
                1,
                'Identifiant de connexion'
            );

            if (is_string($identifiant)) {
                $this->validator->maxLength(
                    'identifiant_connexion',
                    $identifiant,
                    100,
                    'Identifiant de connexion'
                );
            }
        }

        $this->validator->required(
            'password',
            $password,
            'Mot de passe'
        );

        if ($password !== null && $password !== '') {
            $this->validator->minLength(
                'password',
                $password,
                1,
                'Mot de passe'
            );

            if (is_string($password)) {
                $this->validator->maxLength(
                    'password',
                    $password,
                    255,
                    'Mot de passe'
                );
            }
        }

        return $this->validator->isValid();
    }

    public function validateNewPassword(array $data): bool
    {
        $this->validator = new Validator();

        $password = $data['password'] ?? null;

        $this->validator->required(
            'password',
            $password,
            'Mot de passe'
        );

        if ($password !== null && $password !== '') {
            $this->validator->strongPassword(
                'password',
                $password
            );

            if (is_string($password)) {
                $this->validator->maxLength(
                    'password',
                    $password,
                    255,
                    'Mot de passe'
                );
            }
        }

        return $this->validator->isValid();
    }

    public function getErrors(): array
    {
        return $this->validator->getErrors();
    }
}