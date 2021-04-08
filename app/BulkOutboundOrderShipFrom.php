<?php

namespace App;

class BulkOutboundOrderShipFrom
{
    protected $fields = [
        'contact_name',
        'phone',
        'street1',
        'street2',
        'street3',
        'country',
        'state',
        'city',
        'postal_code',
    ];
    protected $attributes = [];

    public function __construct($json)
    {
        $this->fill($json);
    }

    public function fill($json)
    {
        if (is_array($json) || is_object($json)) {
            $jo = (array) $json;
        } else {
            $jo = json_decode($json, true);
        }

        foreach ($this->fields as $field) {
            if (isset($jo[$field])) {
                $this->attributes[$field] = $jo[$field];
            }
        }
    }

    public function isValidate()
    {
        if (count($this->fields) != count($this->attributes)) {
            return false;
        }
        return true;
    }

    public function toArray()
    {
        return $this->attributes;
    }
}
