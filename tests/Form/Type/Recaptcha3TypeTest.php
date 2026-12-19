<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\Tests\Form\Type;

use FlexibleUx\RecaptchaBundle\Form\Type\Recaptcha3Type;
use FlexibleUx\RecaptchaBundle\Tests\BundleTestCase;
use FlexibleUx\RecaptchaBundle\Validator\Constraints\Recaptcha3;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\Validator\Constraints\Length;

/**
 * The field inside a real form of a real application: what it renders for the Stimulus
 * controller, and what a submission goes through.
 */
final class Recaptcha3TypeTest extends BundleTestCase
{
    public function testItIsUnmappedAndKeepsItsErrors(): void
    {
        $field = $this->createContactForm()->get('recaptcha');

        self::assertFalse($field->getConfig()->getMapped());
        self::assertFalse($field->getConfig()->getErrorBubbling());
        self::assertFalse($field->isRequired());
    }

    public function testTheActionDefaultsToTheHomepage(): void
    {
        self::bootKernel(['bundle_config' => self::CONFIG]);
        $form = self::getContainer()->get('test.form.factory')->create(Recaptcha3Type::class);

        self::assertSame('homepage', $form->getConfig()->getOption('action_name'));
    }

    public function testItValidatesItselfExpectingItsOwnAction(): void
    {
        $constraints = $this->createContactForm()->get('recaptcha')->getConfig()->getOption('constraints');

        self::assertCount(1, $constraints);
        self::assertInstanceOf(Recaptcha3::class, $constraints[0]);
        self::assertSame('contact', $constraints[0]->action);
    }

    public function testAGivenConstraintExpectsTheActionOfTheFieldAndStaysUntouched(): void
    {
        $given = new Recaptcha3(message: 'contact.recaptcha.invalid', scoreThreshold: 0.8);

        $constraints = $this->createContactForm(['constraints' => [$given]])->get('recaptcha')->getConfig()->getOption('constraints');

        self::assertCount(1, $constraints);
        self::assertSame('contact', $constraints[0]->action);
        self::assertSame('contact.recaptcha.invalid', $constraints[0]->message);
        self::assertSame(0.8, $constraints[0]->scoreThreshold);
        // The field works on a copy: the same constraint may be given to another field.
        self::assertNull($given->action);
    }

    public function testAGivenConstraintThatNamesAnActionKeepsIt(): void
    {
        $given = new Recaptcha3(action: 'contact/send');

        $constraints = $this->createContactForm(['constraints' => $given])->get('recaptcha')->getConfig()->getOption('constraints');

        self::assertSame([$given], $constraints);
    }

    public function testOtherConstraintsDoNotReplaceItsOwn(): void
    {
        $length = new Length(max: 4096);

        $constraints = $this->createContactForm(['constraints' => [$length]])->get('recaptcha')->getConfig()->getOption('constraints');

        self::assertCount(2, $constraints);
        self::assertSame($length, $constraints[0]);
        self::assertInstanceOf(Recaptcha3::class, $constraints[1]);
        self::assertSame('contact', $constraints[1]->action);
    }

    #[DataProvider('provideActionsGoogleRefuses')]
    public function testAnActionGoogleWouldRefuseIsAnInvalidOption(string $action): void
    {
        $this->expectException(InvalidOptionsException::class);
        $this->expectExceptionMessage('"action_name"');

        $this->createContactForm(['action_name' => $action]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideActionsGoogleRefuses(): iterable
    {
        yield 'empty' => [''];
        yield 'a space' => ['contact form'];
        yield 'a hyphen' => ['contact-form'];
    }

    public function testTheWidgetIsAHiddenInputBoundToTheController(): void
    {
        $document = $this->render('{{ form_widget(form.recaptcha) }}', ['form' => $this->createContactForm()->createView()]);
        $input = $document->querySelector('input');

        self::assertSame('hidden', $input->getAttribute('type'));
        self::assertSame('contact[recaptcha]', $input->getAttribute('name'));
        self::assertSame('recaptcha3', $input->getAttribute('data-controller'));
        self::assertSame('the-site-key', $input->getAttribute('data-recaptcha3-site-key-value'));
        self::assertSame('contact', $input->getAttribute('data-recaptcha3-action-value'));
        self::assertSame('https://www.google.com/recaptcha/api.js?render=the-site-key', $input->getAttribute('data-recaptcha3-src-value'));
        self::assertFalse($input->hasAttribute('data-recaptcha3-nonce-value'));
        self::assertFalse($input->hasAttribute('required'));
        // Nothing but the input: no inline script that a Content Security Policy would block.
        self::assertSame(1, $document->body->childElementCount);
        self::assertNull($document->querySelector('script'));
    }

    public function testTheLocaleTheHostAndTheNonceReachTheController(): void
    {
        $form = $this->createContactForm(
            ['locale' => 'pt_BR', 'script_nonce_csp' => 'the-nonce'],
            ['host' => 'www.recaptcha.net'],
        );

        $input = $this->render('{{ form_widget(form.recaptcha) }}', ['form' => $form->createView()])->querySelector('input');

        self::assertSame('https://www.recaptcha.net/recaptcha/api.js?render=the-site-key&hl=pt-BR', $input->getAttribute('data-recaptcha3-src-value'));
        self::assertSame('the-nonce', $input->getAttribute('data-recaptcha3-nonce-value'));
    }

    public function testAControllerOfTheApplicationStaysBound(): void
    {
        $form = $this->createContactForm(['attr' => ['data-controller' => 'analytics', 'data-analytics-id-value' => '7']]);

        $input = $this->render('{{ form_widget(form.recaptcha) }}', ['form' => $form->createView()])->querySelector('input');

        self::assertSame('analytics recaptcha3', $input->getAttribute('data-controller'));
        self::assertSame('7', $input->getAttribute('data-analytics-id-value'));
        self::assertSame('contact', $input->getAttribute('data-recaptcha3-action-value'));
    }

    public function testTheViewTellsATemplateWhatItNeeds(): void
    {
        $vars = $this->createContactForm(['locale' => 'ca', 'notice' => true])->createView()['recaptcha']->vars;

        self::assertTrue($vars['enabled']);
        self::assertSame('the-site-key', $vars['site_key']);
        self::assertSame('www.google.com', $vars['host']);
        self::assertSame('contact', $vars['action_name']);
        self::assertSame('ca', $vars['locale']);
        self::assertNull($vars['script_nonce_csp']);
        self::assertTrue($vars['notice']);
        self::assertSame('https://www.google.com/recaptcha/api.js?render=the-site-key&hl=ca', $vars['api_url']);
    }

    public function testTheRowIsTheWidgetAloneByDefault(): void
    {
        $document = $this->render('{{ form_row(form.recaptcha) }}', ['form' => $this->createContactForm()->createView()]);

        self::assertSame(1, $document->body->childElementCount);
        self::assertSame('INPUT', $document->body->firstElementChild->tagName);
    }

    public function testTheRowShowsTheNoticeThatStandsForTheBadge(): void
    {
        $form = $this->createContactForm(['notice' => true]);

        $notice = $this->render('{{ form_row(form.recaptcha) }}', ['form' => $form->createView()])->querySelector('p');

        self::assertSame('recaptcha-notice', $notice->getAttribute('class'));
        self::assertSame(
            'This site is protected by reCAPTCHA and the Google Privacy Policy and Terms of Service apply.',
            $notice->textContent,
        );
        $links = $notice->querySelectorAll('a');
        self::assertCount(2, $links);
        self::assertSame('https://policies.google.com/privacy', $links[0]->getAttribute('href'));
        self::assertSame('https://policies.google.com/terms', $links[1]->getAttribute('href'));
    }

    public function testTheNoticeTakesTheAttributesAndTheLanguageOfTheApplication(): void
    {
        $form = $this->createContactForm(['notice' => true, 'notice_attr' => ['class' => 'text-xs text-gray-500', 'data-test' => 'a "quoted" value']]);
        self::getContainer()->get('test.translator')->setLocale('ca');

        $notice = $this->render('{{ form_row(form.recaptcha) }}', ['form' => $form->createView()])->querySelector('p');

        self::assertSame('text-xs text-gray-500', $notice->getAttribute('class'));
        self::assertSame('a "quoted" value', $notice->getAttribute('data-test'));
        self::assertStringStartsWith('Aquest lloc està protegit per reCAPTCHA', $notice->textContent);
        self::assertSame('Política de privadesa', $notice->querySelector('a')->textContent);
    }

    public function testASubmissionWithATokenGoogleAcceptsIsValid(): void
    {
        $form = $this->createContactForm();
        $this->googleAnswers(['success' => true, 'score' => 0.9, 'action' => 'contact']);

        $form->submit(['name' => 'Ada', 'recaptcha' => 'the-token']);

        self::assertTrue($form->isSynchronized());
        self::assertTrue($form->isValid());
        self::assertSame(['name' => 'Ada'], $form->getData());
        self::assertCount(1, $this->requests);
        self::assertSame('the-token', $this->requests[0]['fields']['response']);
    }

    public function testATokenIssuedForAnotherActionIsRefusedOnTheField(): void
    {
        $form = $this->createContactForm();
        // A genuine token with a human score, obtained on another page of the site.
        $this->googleAnswers(['success' => true, 'score' => 0.9, 'action' => 'newsletter']);

        $form->submit(['name' => 'Ada', 'recaptcha' => 'the-token']);

        self::assertFalse($form->isValid());
        self::assertSame(
            ['We could not confirm that this form was sent by a person. Please try again.'],
            self::messages($form->get('recaptcha')),
        );
        self::assertSame([], self::messages($form));
    }

    public function testASubmissionWithoutATokenIsRefusedOnTheFieldWithoutAskingGoogle(): void
    {
        $form = $this->createContactForm();
        $this->googleAnswers(['success' => true, 'score' => 0.9, 'action' => 'contact']);

        // What a bot posting the form directly sends, or a browser that blocks Google.
        $form->submit(['name' => 'Ada']);

        self::assertFalse($form->isValid());
        self::assertSame(
            ['Google\'s spam protection could not be loaded. Please reload the page and try again.'],
            self::messages($form->get('recaptcha')),
        );
        self::assertSame([], self::messages($form));
        self::assertSame([], $this->requests);
    }

    public function testTheErrorsAreTranslatedAndRenderedInTheRow(): void
    {
        $form = $this->createContactForm();
        self::getContainer()->get('test.translator')->setLocale('es');

        $form->submit(['name' => 'Ada']);
        $document = $this->render('{{ form_row(form.recaptcha) }}', ['form' => $form->createView()]);

        self::assertSame(
            'No se ha podido cargar la protección antispam de Google. Recargue la página y vuelva a intentarlo.',
            $document->querySelector('ul > li')->textContent,
        );
        // The errors come after the input they belong to.
        self::assertSame('INPUT', $document->body->firstElementChild->tagName);
    }

    public function testARefusedTokenIsNotRenderedBack(): void
    {
        $form = $this->createContactForm();
        $this->googleAnswers(['success' => false, 'error-codes' => ['timeout-or-duplicate']]);

        $form->submit(['name' => 'Ada', 'recaptcha' => 'the-token']);
        $input = $this->render('{{ form_widget(form.recaptcha) }}', ['form' => $form->createView()])->querySelector('input');

        self::assertFalse($form->isValid());
        // A token is good for one verification: the page gets none back and asks for another.
        self::assertFalse($input->hasAttribute('value'));
    }

    public function testDisabledItIsAPlainHiddenInputThatAcceptsAnything(): void
    {
        $form = $this->createContactForm(['notice' => true], ['enabled' => false]);
        $this->googleAnswers(['success' => false, 'error-codes' => ['invalid-input-response']]);

        $view = $form->createView();
        $document = $this->render('{{ form_row(form.recaptcha) }}', ['form' => $view]);
        $input = $document->querySelector('input');

        self::assertFalse($view['recaptcha']->vars['enabled']);
        self::assertSame('hidden', $input->getAttribute('type'));
        self::assertFalse($input->hasAttribute('data-controller'));
        self::assertFalse($input->hasAttribute('data-recaptcha3-site-key-value'));
        // No badge to stand for either.
        self::assertNull($document->querySelector('p'));

        $form->submit(['name' => 'Ada']);

        self::assertTrue($form->isValid());
        self::assertSame([], $this->requests);
    }

    /**
     * A contact form of one text field and the captcha, issued for the `contact` action.
     *
     * @param array<string, mixed> $fieldOptions
     * @param array<string, mixed> $bundleConfig
     */
    private function createContactForm(array $fieldOptions = [], array $bundleConfig = []): FormInterface
    {
        self::bootKernel(['bundle_config' => $bundleConfig + self::CONFIG]);

        return self::getContainer()->get('test.form.factory')
            ->createNamedBuilder('contact')
            ->add('name', TextType::class)
            ->add('recaptcha', Recaptcha3Type::class, $fieldOptions + ['action_name' => 'contact'])
            ->getForm();
    }

    /**
     * @return list<string>
     */
    private static function messages(FormInterface $form): array
    {
        $messages = [];
        foreach ($form->getErrors() as $error) {
            $messages[] = $error->getMessage();
        }

        return $messages;
    }
}
