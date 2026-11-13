<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Domain\Broadcast;

/**
 * An announcement, validated before anything is written. The limits are the
 * legacy's (`public/admin_dash/ajax/_notify_common.php:36`, `public/admin_dash/ajax/_notify_common.php:37`).
 */
final readonly class BroadcastDraft
{
    public const TITLE_MAX = 120;
    public const BODY_MAX = 1000;
    public const AUDIENCE_KIND_MAX = 16;
    public const AUDIENCE_LABEL_MAX = 255;

    private function __construct(
        public string $title,
        public string $body,
        public string $audienceKind,
        public string $audienceLabel,
        public string $audienceJson,
        public int $parents,
    ) {}

    /**
     * @throws \DomainException on an empty or over-long field
     */
    public static function of(string $title, string $body, string $audienceKind, string $audienceLabel, string $audienceJson, int $parents): self
    {
        $title = trim($title);
        $body = trim($body);

        if ($title === '' || mb_strlen($title) > self::TITLE_MAX) {
            throw new \DomainException('Le titre est requis (' . self::TITLE_MAX . ' caractères max).');
        }
        if ($body === '' || mb_strlen($body) > self::BODY_MAX) {
            throw new \DomainException('Le message est requis (' . self::BODY_MAX . ' caractères max).');
        }
        // `public/admin_dash/ajax/notify_send.php:39`: an announcement to nobody is refused, not recorded.
        if ($parents < 1) {
            throw new \DomainException('Aucun parent ne correspond à cette sélection.');
        }
        if ($audienceKind === '' || mb_strlen($audienceKind) > self::AUDIENCE_KIND_MAX) {
            throw new \DomainException('Le public visé est invalide.');
        }
        if (mb_strlen($audienceLabel) > self::AUDIENCE_LABEL_MAX) {
            throw new \DomainException('Le libellé du public est trop long.');
        }

        return new self($title, $body, $audienceKind, $audienceLabel, $audienceJson, $parents);
    }
}
