<?php

namespace App\Exceptions;

use DomainException;

/**
 * A business rule (PLAN §3.3) refused an action. The message is Indonesian
 * and safe to show the user: controllers catch this and flash getMessage().
 */
class DomainRuleException extends DomainException {}
