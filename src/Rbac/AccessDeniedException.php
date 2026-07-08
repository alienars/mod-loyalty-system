<?php

namespace LoyaltySystem\Rbac;

/**
 * Phase 13 — Thrown when an admin attempts an action they don't have
 * the required scope for.
 *
 * The exception carries the attempted action + required scope so the
 * `AdminRouter` can render an informative access-denied page and
 * write a `rbac.access_denied` audit row with the full context.
 */
class AccessDeniedException extends \RuntimeException
{
    /** @var string */
    private $requiredScope;
    /** @var string */
    private $attemptedAction;

    public function __construct($requiredScope, $attemptedAction, $message = '')
    {
        parent::__construct($message ?: "Access denied: missing scope '{$requiredScope}' for action '{$attemptedAction}'.");
        $this->requiredScope = (string) $requiredScope;
        $this->attemptedAction = (string) $attemptedAction;
    }

    public function getRequiredScope()
    {
        return $this->requiredScope;
    }

    public function getAttemptedAction()
    {
        return $this->attemptedAction;
    }
}
