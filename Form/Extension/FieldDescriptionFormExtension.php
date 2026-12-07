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
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The "Descrição" textarea of the core contact and company field form (fixed fields too). The field form and the fields API
 * (POST/PATCH/PUT /api/fields/{object}, key "description") both use FieldType, so one field covers both. Core's template does not
 * list it, so form_end() renders it at the bottom; FieldDescriptionSubscriber's script moves it below the Label. Core is not touched.
 *
 * Always required, on a new and on an existing field, on the screen and through the API: the value that ends up saved must not be empty (an API PATCH/PUT without the key keeps the stored text, so it passes only when one is stored). The text is not a column of the field: it
 * waits in FieldDescriptionPending and FieldDescriptionSubscriber writes it to the glossary table on the field's post-save.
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

        $builder->add('description', TextareaType::class, [
            'mapped'     => false,
            'required'   => true,
            'trim'       => true,
            'data'       => $current,
            'label'      => 'Descrição',
            'label_attr' => ['class' => 'control-label'],
            'attr'       => [
                'class'       => 'form-control',
                'rows'        => 3,
                'maxlength'   => FieldDescriptionStore::MAX_LENGTH,
            ],
        ]);

        // PUT/PATCH without the key keep the stored text: only a key that was sent changes it.
        $sent = false;
        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event) use (&$sent): void {
            $data = $event->getData();
            $sent = is_array($data) && array_key_exists('description', $data);
        });
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use (&$sent, $current, $isApi, $isNew): void {
            $form  = $event->getForm();
            $field = $form->getData();
            $child = $form->get('description');
            // Validated here, not with NotBlank: an unsubmitted child (PATCH without the key) skips constraints, and a PUT without the
            // key submits null (clearMissing) although a text is stored. The effective value is the sent text, else the stored one.
            $text = $sent ? trim((string) $child->getData()) : trim((string) $current);
            if ('' === $text) {
                $child->addError(new FormError($isApi ? 'description required' : ($isNew ? 'Descrição é obrigatória em campos novos.' : 'Descrição é obrigatória.')));
            } elseif (mb_strlen($text) > FieldDescriptionStore::MAX_LENGTH) {
                $child->addError(new FormError($isApi ? 'description too long (max '.FieldDescriptionStore::MAX_LENGTH.')' : 'Descrição deve ter no máximo '.FieldDescriptionStore::MAX_LENGTH.' caracteres.'));
            }
            if ($field instanceof LeadField && $sent && $child->isSubmitted()) {
                $this->pending->set($field, $text);
            }
        });
    }
}
