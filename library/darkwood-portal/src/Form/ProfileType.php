<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\User;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Event\PreSubmitEvent;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Intl\Languages;
use Symfony\Component\OptionsResolver\OptionsResolver;

use function array_key_exists;
use function is_array;

class ProfileType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('firstname', TextType::class, [
            'required' => false,
        ]);
        $builder->add('lastname', TextType::class, [
            'required' => false,
        ]);
        $builder->add('birthday', DateType::class, [
            'required' => false,
            'widget' => 'single_text',
        ]);
        $builder->add('city', TextType::class, [
            'required' => false,
        ]);
        $builder->add('locale', ChoiceType::class, [
            'required' => false,
            'label' => 'common.profile.infos.locale',
            'help' => 'common.profile.infos.locale_help',
            'placeholder' => 'common.profile.infos.automatic',
            'choices' => User::SUPPORTED_LOCALES,
            'choice_label' => static fn (string $code): string => ucfirst(Languages::getName($code, $code)),
            'choice_translation_domain' => false,
        ]);
        // A form opened before the field was added must not reset an existing choice.
        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (PreSubmitEvent $event): void {
            $data = $event->getData();
            if (is_array($data) && !array_key_exists('locale', $data)) {
                $data['locale'] = $event->getForm()->getData()->getLocale();
                $event->setData($data);
            }
        });
        $builder->add('comment', TextareaType::class, [
            'required' => false,
        ]);
        $builder->add('image', FileType::class, [
            'required' => false,
        ]);
        $builder->add('current_password', PasswordType::class, [
            'mapped' => false,
            'required' => false,
        ]);
        $builder->add('plainPassword', RepeatedType::class, [
            'type' => PasswordType::class,
            'invalid_message' => 'fos_user.password.mismatch',
            'required' => false,
            'mapped' => false,
        ]);
        $builder->add('totpEnabled', CheckboxType::class, [
            'mapped' => false,
            'required' => false,
            'label' => 'Enable two-factor authentication (TOTP)',
            'data' => (bool) $options['totp_enabled'],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'totp_enabled' => false,
        ]);
        $resolver->setAllowedTypes('totp_enabled', 'bool');
    }
}
