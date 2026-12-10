<?php

namespace App\Service;

use flight\Session;

class Flash
{
    private Session $session;

    private const MESSAGES = 'flash_messages';
    private const ERRORS = 'flash_errors';
    private const OLD = 'flash_old';

    public function __construct(Session $session)
    {
        $this->session = $session;
    }

    public function add(string $type, string $message): void
    {
        $messages = $this->session->get(self::MESSAGES) ?? [];

        $messages[] = [
            'type' => $type,
            'message' => $message,
        ];

        $this->session->set(self::MESSAGES, $messages);
    }

    public function success(string $message): void
    {
        $this->add('success', $message);
    }

    public function error(string $message): void
    {
        $this->add('error', $message);
    }

    public function warning(string $message): void
    {
        $this->add('warning', $message);
    }

    public function setErrors(array $errors): void
    {
        $this->session->set(self::ERRORS, $errors);
    }

    public function setOld(array $values): void
    {
        unset($values['password'], $values['password_confirmation']);

        $this->session->set(self::OLD, $values);
    }

    public function consumeMessages(): array
    {
        $messages = $this->session->get(self::MESSAGES) ?? [];
        $this->session->delete(self::MESSAGES);

        return $messages;
    }

    public function consumeErrors(): array
    {
        $errors = $this->session->get(self::ERRORS) ?? [];
        $this->session->delete(self::ERRORS);

        return $errors;
    }

    public function consumeOld(): array
    {
        $old = $this->session->get(self::OLD) ?? [];
        $this->session->delete(self::OLD);

        return $old;
    }
}
