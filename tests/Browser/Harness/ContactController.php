<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\Tests\Browser\Harness;

use FlexibleUx\RecaptchaBundle\Event\RecaptchaVerifiedEvent;
use FlexibleUx\RecaptchaBundle\Form\Type\Recaptcha3Type;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Constraints\Length;
use Twig\Environment;

/**
 * Renders the one page the browser tests drive: a contact form of a name and the captcha,
 * with two submit buttons, and - after a submission - what the server made of it.
 *
 * The name must be three characters long, a rule only the server knows: it is how a test
 * gets a form refused although its token was accepted.
 *
 * Query parameters: `name` (the initial name, `Ada`), `google` (which Google the page
 * loads: `ok`, or `blocked` for one that cannot be reached), `behaviour` and `score`
 * (passed on to the fake `api.js`, see fake-google-api.js) and `timeout` (how long the
 * controller waits for a token, in milliseconds).
 */
final class ContactController
{
    private ?RecaptchaVerifiedEvent $verification = null;

    public function __construct(
        private readonly Environment $twig,
        private readonly FormFactoryInterface $formFactory,
    ) {
    }

    public function onVerified(RecaptchaVerifiedEvent $event): void
    {
        $this->verification = $event;
    }

    public function __invoke(Request $request): Response
    {
        $query = $request->query;

        $form = $this->formFactory
            ->createNamedBuilder('contact', FormType::class, ['name' => $query->getString('name', 'Ada')])
            ->add('name', TextType::class, ['constraints' => [new Length(min: 3)]])
            ->add('recaptcha', Recaptcha3Type::class, [
                'action_name' => 'contact',
                'attr' => $query->has('timeout') ? ['data-recaptcha3-timeout-value' => $query->getInt('timeout')] : [],
            ])
            ->getForm();
        $form->handleRequest($request);

        $outcome = 'new';
        if ($form->isSubmitted()) {
            $outcome = $form->isValid() ? 'sent' : 'refused';
        }

        return new Response($this->twig->render('contact.html.twig', [
            'form' => $form->createView(),
            'outcome' => $outcome,
            'name' => $form->get('name')->getData(),
            'button' => $request->request->has('draft') ? 'draft' : ($request->request->has('send') ? 'send' : ''),
            'verification' => $this->verification?->result,
            // The origin that stands for https://www.google.com: a route of this kernel, or a
            // path nothing answers on.
            'google_origin' => 'blocked' === $query->getString('google', 'ok') ? '/blocked-google' : '/fake-google',
            'google_query' => array_filter([
                'behaviour' => $query->getString('behaviour'),
                'score' => $query->getString('score'),
            ], static fn (string $value): bool => '' !== $value),
        ]));
    }
}
