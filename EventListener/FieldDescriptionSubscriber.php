<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\EventListener;

use Mautic\LeadBundle\Event\LeadFieldEvent;
use Mautic\LeadBundle\LeadEvents;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionStore;
use MauticPlugin\MauticMcpBundle\Service\Glossary\GlossaryState;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Keeps the field descriptions in step with the core contact and company fields: a saved field writes its staged description and flags
 * the glossary stale; a deleted field loses its description.
 */
class FieldDescriptionSubscriber implements EventSubscriberInterface
{
    public function __construct(private FieldDescriptionStore $store, private GlossaryState $state)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            LeadEvents::FIELD_POST_SAVE   => ['onPostSave', 0],
            LeadEvents::FIELD_POST_DELETE => ['onPostDelete', 0],
        ];
    }

    public function onPostSave(LeadFieldEvent $event): void
    {
        $field = $event->getField();
        $this->store->persistStaged((string) $field->getObject(), '', (string) $field->getAlias());
        // A new or renamed field changes the glossary even without a description (it becomes a "missing" entry).
        $this->state->markStale();
    }

    public function onPostDelete(LeadFieldEvent $event): void
    {
        $field = $event->getField();
        $this->store->delete((string) $field->getObject(), '', (string) $field->getAlias());
    }
}
