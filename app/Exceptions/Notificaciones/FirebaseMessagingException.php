<?php

namespace App\Exceptions\Notificaciones;

use RuntimeException;

class FirebaseMessagingException extends RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        public readonly string $firebaseStatus,
        public readonly ?string $fcmErrorCode = null,
        public readonly ?string $retryAfter = null,
    ) {
        parent::__construct(
            'Firebase rechazó el mensaje: HTTP '
                .$httpStatus." ({$firebaseStatus})."
        );
    }

    public function tokenNoRegistrado(): bool
    {
        return $this->httpStatus === 404
            && $this->fcmErrorCode === 'UNREGISTERED';
    }

    public function requiereRenovarCredenciales(): bool
    {
        return $this->httpStatus === 401
            && $this->firebaseStatus === 'UNAUTHENTICATED'
            && $this->fcmErrorCode !== 'THIRD_PARTY_AUTH_ERROR';
    }

    public function esReintentable(): bool
    {
        return in_array(
            $this->httpStatus,
            [429, 500, 502, 503, 504],
            true
        );
    }
}
