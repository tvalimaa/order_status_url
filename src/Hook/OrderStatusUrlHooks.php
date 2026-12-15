<?php

namespace Drupal\order_status_url\Hook;

use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\Core\Utility\Token;

/**
 * Hook implementations for the Order Status URL module.
 */
class OrderStatusUrlHooks {

  use StringTranslationTrait;

  /**
   * Constructs an OrderStatusUrlHooks instance.
   *
   * @param \Drupal\Core\Utility\Token $token
   *   The token service.
   * @param \Drupal\Core\Extension\ModuleExtensionList $moduleExtensionList
   *   The module extension list service.
   */
  public function __construct(
    protected readonly Token $token,
    protected readonly ModuleExtensionList $moduleExtensionList,
  ) {}

  /**
   * Implements hook_theme().
   */
  #[Hook('theme')]
  public function theme(): array {
    return [
      'order_status_page' => [
        'variables' => [
          'order' => NULL,
          'status_label' => NULL,
        ],
        'template' => 'order-status-page',
      ],
    ];
  }

  /**
   * Implements hook_theme_suggestions_order_status_page().
   */
  #[Hook('theme_suggestions_order_status_page')]
  public function themeSuggestionsOrderStatusPage(array $variables): array {
    $suggestions = [];
    if (!empty($variables['order']) && $variables['order'] instanceof OrderInterface) {
      $suggestions[] = 'order_status_page__' . $variables['order']->bundle();
    }
    return $suggestions;
  }

  /**
   * Implements hook_token_info().
   *
   * Adds a token under the existing 'commerce_order' token type (provided
   * by the Token module's automatic entity token support) so the guest
   * order status URL can be inserted into order receipt emails or any
   * other token-aware field without custom code.
   */
  #[Hook('token_info')]
  public function tokenInfo(): array {
    return [
      'tokens' => [
        'commerce_order' => [
          'order-status-url' => [
            'name' => $this->t('Order status URL'),
            'description' => $this->t('The absolute URL of the guest order status lookup page for this order (requires the Order Status URL module).'),
          ],
        ],
      ],
    ];
  }

  /**
   * Implements hook_tokens().
   */
  #[Hook('tokens')]
  public function tokens(string $type, array $tokens, array $data, array $options, BubbleableMetadata $bubbleable_metadata): array {
    $replacements = [];

    if ($type !== 'commerce_order' || empty($data['commerce_order'])) {
      return $replacements;
    }

    /** @var \Drupal\commerce_order\Entity\OrderInterface $order */
    $order = $data['commerce_order'];

    foreach ($tokens as $name => $original) {
      if ($name === 'order-status-url') {
        $url = Url::fromRoute('order_status_url.guest_order_status', [
          'uuid' => $order->uuid(),
        ], ['absolute' => TRUE]);

        $bubbleable_metadata->addCacheableDependency($order);
        $bubbleable_metadata->addCacheTags(['config:order_status_url.settings']);

        $replacements[$original] = $url->toString();
      }
    }

    return $replacements;
  }

  /**
   * Implements hook_preprocess_commerce_order_receipt().
   *
   * Supplies 'order_status_url' so a theme's commerce-order-receipt.html.twig
   * (or a block-override child template extending it) can render a link
   * inside the 'additional_information' block, rather than the link only
   * being appendable after the whole receipt via hook_mail_alter().
   *
   * Guest orders only; registered customers already have
   * /user/{user}/orders/{commerce_order}.
   */
  #[Hook('preprocess_commerce_order_receipt')]
  public function preprocessCommerceOrderReceipt(array &$variables): void {
    $order = $variables['order_entity'] ?? NULL;

    if (!$order instanceof OrderInterface) {
      return;
    }

    if ((int) $order->getCustomerId() !== 0) {
      return;
    }

    $variables['order_status_url'] = $this->token->replace(
      '[commerce_order:order-status-url]',
      ['commerce_order' => $order]
    );
  }

  /**
   * Implements hook_theme_registry_alter().
   *
   * Points the 'commerce_order_receipt' theme hook at this module's own
   * templates/commerce-order-receipt.html.twig (a block override adding
   * the guest order status link), so the receipt email picks up the
   * link without requiring any theme-level template file.
   *
   * If the active theme (or a base theme) already provides its own
   * commerce-order-receipt.html.twig, Drupal's normal theme registry
   * building will have already pointed this hook's 'path' at that
   * theme's templates directory by the time this hook runs. In that
   * case we deliberately do nothing, so a theme override always takes
   * precedence over this module's copy.
   */
  #[Hook('theme_registry_alter')]
  public function themeRegistryAlter(array &$theme_registry): void {
    if (empty($theme_registry['commerce_order_receipt'])) {
      return;
    }

    $info = &$theme_registry['commerce_order_receipt'];

    $commerce_order_templates_path = $this->moduleExtensionList->getPath('commerce_order') . '/templates';

    // If 'path' no longer points at commerce_order's own templates
    // directory, something else (almost certainly a theme) has already
    // overridden this template. Don't clobber that.
    if (!isset($info['path']) || $info['path'] !== $commerce_order_templates_path) {
      return;
    }

    $info['path'] = $this->moduleExtensionList->getPath('order_status_url') . '/templates';

    // The theme registry caches file paths and mtimes per hook; make
    // sure our override's timestamp is included so cache invalidation
    // still works correctly if this template is edited.
    $info['template'] = 'commerce-order-receipt';
  }

}
