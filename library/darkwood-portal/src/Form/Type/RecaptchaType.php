<?php

declare(strict_types=1);

namespace App\Form\Type;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The existing captcha field supports Turnstile when configured for the deployment.
 */
final class RecaptchaType extends AbstractType
{
    public function __construct(
        private readonly string $siteKey,
        private readonly bool $enabled,
        private readonly string $turnstileSiteKey = '',
    ) {}

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $turnstile = $this->turnstileSiteKey !== '';
        $siteKey = $turnstile ? $this->turnstileSiteKey : $this->siteKey;
        $view->vars['public_key'] = $siteKey;
        $view->vars['recaptcha_enabled'] = $this->enabled && $siteKey !== '';
        $view->vars['turnstile_enabled'] = $turnstile;
        $view->vars['captcha_action'] = $options['captcha_action'];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'mapped' => false,
            'compound' => false,
            'captcha_action' => '',
        ]);
        $resolver->setAllowedTypes('captcha_action', 'string');
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'recaptcha';
    }
}
