<?php

namespace App\Exceptions;

/**
 * A scheduling rule (R4) refused the shipment form. `field` names the form
 * input the message belongs to (vehicle_id, driver_id, scheduled_date), so
 * the controller can show it as a validation error under that field.
 */
class ShipmentRuleException extends DomainRuleException
{
    public function __construct(string $message, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }
}
