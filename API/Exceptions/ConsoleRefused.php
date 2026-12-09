<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\API\Exceptions;

use AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\HttpStatusAware;

/**
 * Every refusal the console makes, with the HTTP status a controller should
 * answer. The message is French and user-facing; `errorCode` is for the caller's
 * logic and is English and stable.
 *
 * Named `errorCode`, not `code`: `\Exception::$code` is a non-readonly parent
 * property, and a readonly redeclaration of it is a fatal on PHP 8.5.
 */
final class ConsoleRefused extends \RuntimeException implements HttpStatusAware
{
    private function __construct(
        string $message,
        public readonly int $status,
        public readonly string $errorCode,
    ) {
        parent::__construct($message);
    }

    /** ErrorStage answers with this status. Without it every refusal is an opaque 500. */
    public function httpStatus(): int
    {
        return $this->status;
    }

    /** No identity at all: a guest. Answered 401, never resolved to a seat. */
    public static function unauthenticated(): self
    {
        return new self('Session requise.', 401, 'unauthenticated');
    }

    /** Identified, but no seat in `a_elimu_super_admins` states an admitted role. */
    public static function notAnOperator(): self
    {
        return new self('Accès réservé aux super-administrateurs.', 403, 'not_an_operator');
    }

    /**
     * The seat is an operator, but the bearer credential was not minted with the
     * console's ability. 403, and the reason names the missing ability.
     */
    public static function abilityMissing(): self
    {
        return new self('Ce jeton n’a pas le droit d’administrer la console.', 403, 'ability_missing');
    }

    /** A seat exists and is not active. */
    public static function inactive(): self
    {
        return new self('Votre compte a été désactivé. Contactez un administrateur.', 403, 'inactive');
    }

    /** A credential that is wrong, or an account that is unknown. Deliberately one message. */
    public static function badCredentials(): self
    {
        return new self('Adresse e-mail ou mot de passe incorrect.', 401, 'bad_credentials');
    }

    public static function invalid(string $message): self
    {
        return new self($message, 422, 'invalid');
    }

    public static function notFound(string $what): self
    {
        return new self($what . ' introuvable.', 404, 'not_found');
    }

    public static function conflict(string $message): self
    {
        return new self($message, 409, 'conflict');
    }

    /** A port this module needs is not wired, or the audit row could not be written. Nothing is done. */
    public static function unavailable(): self
    {
        return new self('Service temporairement indisponible.', 503, 'unavailable');
    }
}
