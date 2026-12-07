<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMcpBundle\Form\Extension;

use Mautic\LeadBundle\Entity\LeadField;
use Mautic\LeadBundle\Form\Type\FieldType;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionPending;
use MauticPlugin\MauticMcpBundle\Service\Glossary\FieldDescriptionStore;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * The "Descrição" textarea of the core contact and company field form (fixed fields too). The field form and the fields API
 * (POST/PATCH/PUT /api/fields/{object}, key "description") both use FieldType, so one field covers both. Core's template does not
 * list it, so form_end() renders it at the bottom; FieldDescriptionSubscriber's script moves it below the Label. Core is not touched.
 *
 * Required on the screen, new or existing field; through the API required on a new field only (on an existing one, empty deletes). The text is not a column of the field: it
 * waits in FieldDescriptionPending and FieldDescriptionSubscriber writes it to the glossary table on the field's post-save. An API
 * submit without the "description" key keeps the stored text.
 */
class FieldDescriptionFormExtension extends AbstractTypeExtension
{
    public function __construct(
        private FieldDescriptionStore $store,
        private FieldDescriptionPending $pending,
        private RequestStack $requests
    ) {
    }

    public static function getExtendedTypes(): iterable
    {
        return [FieldType::class];
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $field   = $options['data'] ?? null;
        $isNew   = !$field instanceof LeadField || null === $field->getId();
        $current = !$isNew && $field->getAlias() ? $this->store->get((string) $field->getObject(), '', (string) $field->getAlias()) : null;
        $isApi   = str_starts_with((string) $this->requests->getMainRequest()?->getPathInfo(), '/api/');

        // The screen always asks for it; the API only for a new field (PATCH/PUT keep the text when the key is missing, "" deletes).
        $mustFill = $isNew || !$isApi;

        $builder->add('description', TextareaType::class, [
            'mapped'     => false,
            'required'   => $mustFill,
            'data'       => $current,
            'label'      => 'Descrição',
            'label_attr' => ['class' => 'control-label'],
            'attr'       => [
                'class'       => 'form-control',
                'rows'        => 3,
                'maxlength'   => FieldDescriptionStore::MAX_LENGTH,
            ],
            'constraints' => $mustFill ? [new NotBlank(['message' => $isApi ? 'description required' : 'Descrição é obrigatória em campos novos.'])] : [],
        ]);

        // PUT/PATCH without the key keep the stored text: only a key that was sent changes it.
        $sent = false;
        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event) use (&$sent): void {
            $data = $event->getData();
            $sent = is_array($data) && array_key_exists('description', $data);
        });
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use (&$sent): void {
            $form  = $event->getForm();
            $field = $form->getData();
            if ($field instanceof LeadField && $sent && $form->get('description')->isSubmitted()) {
                $this->pending->set($field, (string) $form->get('description')->getData());
            }
        });
    }
}
