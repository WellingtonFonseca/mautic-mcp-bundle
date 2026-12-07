<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\EventListener;

use Doctrine\DBAL\Connection;
use MauticPlugin\CustomObjectsBundle\Event\CustomObjectEvent;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionStore;
use MauticPlugin\MauticMcpBundle\Service\Glossary\GlossaryState;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Keeps the field descriptions in step with the Custom Objects plugin, when it is installed (its events never fire otherwise; the event
 * names are plain strings so this class loads without the plugin): a deleted custom object loses its descriptions, a removed field loses
 * its description, a renamed alias moves them.
 */
class CustomObjectDescriptionSubscriber implements EventSubscriberInterface
{
    // MauticPlugin\CustomObjectsBundle\CustomObjectEvents::ON_CUSTOM_OBJECT_PRE_SAVE / _POST_SAVE / _POST_DELETE
    private const PRE_SAVE    = 'custom.object.on_pre_save';
    private const POST_SAVE   = 'custom.object.on_post_save';
    private const POST_DELETE = 'custom.object.on_post_delete';

    /** @var array<int, string> custom object id => alias before the save */
    private array $previousAlias = [];

    public function __construct(private FieldDescriptionStore $store, private GlossaryState $state, private Connection $db, private ?string $tablePrefix = null)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            self::PRE_SAVE    => ['onPreSave', 0],
            self::POST_SAVE   => ['onPostSave', 0],
            self::POST_DELETE => ['onPostDelete', 0],
        ];
    }

    public function onPreSave(CustomObjectEvent $event): void
    {
        $object = $event->getCustomObject();
        if (null === $object->getId()) {
            return;
        }
        $alias = $this->db->fetchOne(sprintf('SELECT alias FROM %scustom_object WHERE id = :id', $this->tablePrefix ?? ''), ['id' => $object->getId()]);
        if (false !== $alias && null !== $alias) {
            $this->previousAlias[(int) $object->getId()] = (string) $alias;
        }
    }

    public function onPostSave(CustomObjectEvent $event): void
    {
        $object = $event->getCustomObject();
        $alias  = (string) $object->getAlias();
        $id     = (int) $object->getId();

        if (isset($this->previousAlias[$id])) {
            $this->store->renameCustomObject($this->previousAlias[$id], $alias);
            unset($this->previousAlias[$id]);
        }

        // An empty list is a partial save, not "every field removed": leave the rows (the build ignores rows without a live field).
        $keep = [];
        foreach ($object->getCustomFields() as $field) {
            $keep[] = (string) $field->getAlias();
        }
        if ([] !== $keep) {
            $this->store->deleteCustomObjectFieldsExcept($alias, $keep);
        }
        $this->state->markStale();
    }

    public function onPostDelete(CustomObjectEvent $event): void
    {
        $this->store->deleteByCustomObject((string) $event->getCustomObject()->getAlias());
    }
}
