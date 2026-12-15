<?php

namespace Drupal\Tests\order_status_url\Unit\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\order_status_url\Form\OrderStatusVerifyForm;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Exposes the protected captchaEnabled() for testing.
 */
class TestOrderStatusVerifyForm extends OrderStatusVerifyForm {

  /**
   * Exposes the protected captchaEnabled() method for testing.
   */
  public function isCaptchaEnabled(): bool {
    return $this->captchaEnabled();
  }

}

/**
 * @coversDefaultClass \Drupal\order_status_url\Form\OrderStatusVerifyForm
 * @group order_status_url
 */
class OrderStatusVerifyFormTest extends UnitTestCase {

  /**
   * The module handler mock.
   *
   * @var \Drupal\Core\Extension\ModuleHandlerInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  private ModuleHandlerInterface $moduleHandler;

  /**
   * The config factory mock.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  private ConfigFactoryInterface $configFactory;

  /**
   * The flood service mock.
   *
   * @var \Drupal\Core\Flood\FloodInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  private FloodInterface $flood;

  /**
   * The form under test.
   *
   * @var \Drupal\Tests\order_status_url\Unit\Form\TestOrderStatusVerifyForm
   */
  private TestOrderStatusVerifyForm $form;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->moduleHandler = $this->createMock(ModuleHandlerInterface::class);
    $this->configFactory = $this->createMock(ConfigFactoryInterface::class);
    $this->flood = $this->createMock(FloodInterface::class);

    $container = $this->createMock(ContainerInterface::class);
    $container->method('get')->willReturnMap([
      ['module_handler', ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE, $this->moduleHandler],
      ['config.factory', ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE, $this->configFactory],
      ['flood', ContainerInterface::EXCEPTION_ON_INVALID_REFERENCE, $this->flood],
    ]);

    $this->form = TestOrderStatusVerifyForm::create($container);
    $this->form->setStringTranslation($this->getStringTranslationStub());
  }

  /**
   * @covers ::captchaEnabled
   */
  public function testCaptchaDisabledWhenModuleAbsent(): void {
    $this->moduleHandler->method('moduleExists')
      ->with('captcha')
      ->willReturn(FALSE);

    $this->assertFalse($this->form->isCaptchaEnabled());
  }

  /**
   * @covers ::captchaEnabled
   */
  public function testCaptchaEnabledWhenModulePresentAndConfigTrue(): void {
    $this->moduleHandler->method('moduleExists')
      ->with('captcha')
      ->willReturn(TRUE);

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->with('captcha_enabled')->willReturn(TRUE);
    $this->configFactory->method('get')
      ->with('order_status_url.settings')
      ->willReturn($config);

    $this->assertTrue($this->form->isCaptchaEnabled());
  }

  /**
   * @covers ::captchaEnabled
   */
  public function testCaptchaDisabledWhenModulePresentButConfigFalse(): void {
    $this->moduleHandler->method('moduleExists')
      ->with('captcha')
      ->willReturn(TRUE);

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->with('captcha_enabled')->willReturn(FALSE);
    $this->configFactory->method('get')
      ->with('order_status_url.settings')
      ->willReturn($config);

    $this->assertFalse($this->form->isCaptchaEnabled());
  }

  /**
   * Builds a FormStateInterface mock pre-loaded with the given emails.
   *
   * @param string|null $stored
   *   The email stored in form state (what was on the order).
   * @param string $entered
   *   The email the user typed into the form field.
   */
  private function buildFormState(?string $stored, string $entered): FormStateInterface&MockObject {
    $form_state = $this->createMock(FormStateInterface::class);
    $form_state->method('get')->with('order_email')->willReturn($stored);
    $form_state->method('getValue')->with('email')->willReturn($entered);
    return $form_state;
  }

  /**
   * @covers ::validateForm
   */
  public function testNullOrderEmailShortCircuitsWithoutFlood(): void {
    $form_state = $this->buildFormState(NULL, 'any@example.com');

    $form_state->expects($this->once())
      ->method('setErrorByName')
      ->with('email', $this->anything());

    $this->flood->expects($this->never())->method('register');

    $form = [];
    $this->form->validateForm($form, $form_state);
  }

  /**
   * @covers ::validateForm
   */
  public function testCorrectEmailPassesValidation(): void {
    $form_state = $this->buildFormState('guest@example.com', 'guest@example.com');

    $form_state->expects($this->never())->method('setErrorByName');
    $this->flood->expects($this->never())->method('register');

    $form = [];
    $this->form->validateForm($form, $form_state);
  }

  /**
   * @covers ::validateForm
   */
  public function testWrongEmailSetsErrorAndRegistersFlood(): void {
    $form_state = $this->buildFormState('guest@example.com', 'wrong@example.com');

    $form_state->expects($this->once())
      ->method('setErrorByName')
      ->with('email', $this->anything());

    $this->flood->expects($this->once())
      ->method('register')
      ->with(OrderStatusVerifyForm::FLOOD_EVENT, OrderStatusVerifyForm::FLOOD_WINDOW);

    $form = [];
    $this->form->validateForm($form, $form_state);
  }

  /**
   * @covers ::validateForm
   */
  public function testEmailComparisonIsCaseInsensitive(): void {
    $form_state = $this->buildFormState('GUEST@EXAMPLE.COM', 'guest@example.com');

    $form_state->expects($this->never())->method('setErrorByName');
    $this->flood->expects($this->never())->method('register');

    $form = [];
    $this->form->validateForm($form, $form_state);
  }

  /**
   * @covers ::validateForm
   */
  public function testEmailComparisonTrimsWhitespace(): void {
    $form_state = $this->buildFormState('guest@example.com', '  guest@example.com  ');

    $form_state->expects($this->never())->method('setErrorByName');
    $this->flood->expects($this->never())->method('register');

    $form = [];
    $this->form->validateForm($form, $form_state);
  }

  /**
   * @covers ::validateForm
   */
  public function testMixedCaseAndWhitespaceBothNormalised(): void {
    $form_state = $this->buildFormState('  GUEST@EXAMPLE.COM  ', '  guest@example.com  ');

    $form_state->expects($this->never())->method('setErrorByName');
    $this->flood->expects($this->never())->method('register');

    $form = [];
    $this->form->validateForm($form, $form_state);
  }

}
