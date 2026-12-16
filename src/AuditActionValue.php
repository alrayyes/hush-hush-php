<?php

declare(strict_types=1);

namespace HushHush;

use HushHush\Generated\Model\AuditAction;

/**
 * An AuditAction that serializes as the action's own name.
 *
 * The generated AuditAction is a bag of string constants with no instances,
 * yet AuditLogApi::queryAuditLog() types action/not_action as lists of it.
 * ObjectSerializer::toQueryValue() casts what it gets to a string, so this
 * carries the name and gives the cast something to return, the way
 * Iso8601DateTime does for from/to.
 */
final class AuditActionValue extends AuditAction implements \Stringable
{
    public function __construct(private readonly string $name)
    {
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
