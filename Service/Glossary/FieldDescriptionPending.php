<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Glossary;

use Mautic\LeadBundle\Entity\LeadField;

/**
 * The description typed (or sent by the API) for a core field that is being submitted: a new field has no alias before it is saved,
 * so the text waits here, keyed by the field object, until FieldDescriptionSubscriber's post-save hands it to the store.
 */
class FieldDescriptionPending
{
    /** @var \WeakMap<LeadField, string> */
    private \WeakMap $texts;

    public function __construct()
    {
        $this->texts = new \WeakMap();
    }

    public function set(LeadField $field, string $text): void
    {
        $this->texts[$field] = $text;
    }

    /** Returns and forgets the text of this field (null when the submit carried none: keep the stored one). */
    public function take(LeadField $field): ?string
    {
        $text = $this->texts[$field] ?? null;
        unset($this->texts[$field]);

        return $text;
    }
}
