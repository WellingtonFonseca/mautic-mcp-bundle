<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Form\Extension;

use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionPending;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionStore;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;

/**
 * The "Descrição" of a Custom Object field, on the Custom Objects plugin's field form (loaded only when that plugin is installed: the type
 * is named by string). The field has two forms: the modal (a textarea; required on a new and on an existing field) and the panel
 * of the object form (a hidden input per field, carried back by the modal's ajax save). The Custom Objects JS copies the panel's input to
 * the modal by its id suffix, so the same name "description" round-trips. The plugin is not touched.
 *
 * Like the core fields (FieldDescriptionFormExtension), the text is not a column: it waits in FieldDescriptionPending and
 * CustomObjectDescriptionSubscriber writes it to the glossary table when the object is saved.
 */
class CustomFieldDescriptionFormExtension extends AbstractTypeExtension
{
    public function __construct(private FieldDescriptionStore $store, private FieldDescriptionPending $pending)
    {
    }

    public static function getExtendedTypes(): iterable
    {
        return ['MauticPlugin\\CustomObjectsBundle\\Form\\Type\\CustomFieldType'];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isPanel = !empty($options['custom_object_form']);

        // Added in PRE_SET_DATA: the panel entries of the object form get their data by event, and the field is needed to look up the text.
        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event) use ($isPanel): void {
            // A panel entry added by the submit has no data yet when its form is built: it is a new field.
            $field = $event->getData();
            $isNew = !is_object($field) || null === $field->getId();
            $text  = is_object($field) ? $this->pending->peek($field) : null;
            if (null === $text && !$isNew && $field->getAlias() && $field->getCustomObject()) {
                $text = $this->store->get('custom_object', (string) $field->getCustomObject()->getAlias(), (string) $field->getAlias());
            }
            $common = ['mapped' => false, 'required' => !$isPanel, 'trim' => true, 'data' => $text];
            if ($isPanel) {
                $event->getForm()->add('description', HiddenType::class, $common);

                return;
            }
            $event->getForm()->add('description', TextareaType::class, $common + [
                'label'      => 'Descrição',
                'label_attr' => ['class' => 'control-label'],
                'attr'       => ['class' => 'form-control', 'rows' => 3, 'maxlength' => FieldDescriptionStore::MAX_LENGTH],
            ]);
        });

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use ($isPanel): void {
            $form  = $event->getForm();
            $field = $form->getData();
            if (!is_object($field) || !$form->has('description') || !$form->get('description')->isSubmitted()) {
                return;
            }
            $child = $form->get('description');
            $text  = trim((string) $child->getData());
            // The panel's hidden input has no visible error spot: an existing field only fails in the modal.
            if ('' === $text && (!$isPanel || null === $field->getId())) {
                $child->addError(new FormError('Descrição é obrigatória.'));
            } elseif (mb_strlen($text) > FieldDescriptionStore::MAX_LENGTH) {
                $child->addError(new FormError('Descrição deve ter no máximo '.FieldDescriptionStore::MAX_LENGTH.' caracteres.'));
            } else {
                $this->pending->set($field, $text);
            }
        });
    }
}
