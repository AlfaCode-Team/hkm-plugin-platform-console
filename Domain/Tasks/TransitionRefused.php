<?php

declare(strict_types=1);

namespace Plugins\PlatformConsole\Domain\Tasks;

/**
 * A transition the state does not allow. The message is French because it is
 * shown to the super administrator, and it is the same wording the legacy gave.
 */
final class TransitionRefused extends \DomainException {}
