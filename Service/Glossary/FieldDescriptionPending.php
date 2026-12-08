<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Service\Glossary;

/**
 * The description typed (or sent by the API) for a core field (or a Custom Object field) that is being submitted: a new field has no alias before it is saved,
 * so the text waits here, keyed by the field object, until FieldDescriptionSubscriber's post-save hands it to the store.
 */
class FieldDescriptionPending
{
    /** @var \WeakMap<object, string> */
    private \WeakMap $texts;

    public function __construct()
    {
        $this->texts = new \WeakMap();
    }

    public function set(object $field, string $text): void
    {
        $this->texts[$field] = $text;
    }

    /** The text waiting for this field, without forgetting it (null when none). */
    public function peek(object $field): ?string
    {
        return $this->texts[$field] ?? null;
    }

    /** Returns and forgets the text of this field (null when the submit carried none: keep the stored one). */
    public function take(object $field): ?string
    {
        $text = $this->texts[$field] ?? null;
        unset($this->texts[$field]);

        return $text;
    }
}
