<?php

namespace Drupal\Tests\order_status_url\Unit\Routing;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\order_status_url\Routing\RouteSubscriber;
use Drupal\Tests\UnitTestCase;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * Exposes the protected alterRoutes() for testing.
 */
class TestRouteSubscriber extends RouteSubscriber {

  /**
   * Exposes the protected alterRoutes() method for testing.
   */
  public function doAlterRoutes(RouteCollection $collection): void {
    $this->alterRoutes($collection);
  }

}

/**
 * @coversDefaultClass \Drupal\order_status_url\Routing\RouteSubscriber
 * @group order_status_url
 */
class RouteSubscriberTest extends UnitTestCase {

  /**
   * Builds a TestRouteSubscriber with the given config path value.
   */
  private function buildSubscriber(string $path_config): TestRouteSubscriber {
    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')
      ->with('path')
      ->willReturn($path_config);

    $config_factory = $this->createMock(ConfigFactoryInterface::class);
    $config_factory->method('get')
      ->with('order_status_url.settings')
      ->willReturn($config);

    return new TestRouteSubscriber($config_factory);
  }

  /**
   * Builds a RouteCollection containing the guest order status route.
   */
  private function collectionWithRoute(): RouteCollection {
    $collection = new RouteCollection();
    $collection->add(
      'order_status_url.guest_order_status',
      new Route('/order-status/{uuid}')
    );
    return $collection;
  }

  /**
   * @covers ::alterRoutes
   */
  public function testCustomPathIsApplied(): void {
    $collection = $this->collectionWithRoute();
    $this->buildSubscriber('track-order')->doAlterRoutes($collection);

    $this->assertSame(
      '/track-order/{uuid}',
      $collection->get('order_status_url.guest_order_status')->getPath()
    );
  }

  /**
   * @covers ::alterRoutes
   */
  public function testEmptyConfigFallsBackToDefault(): void {
    $collection = $this->collectionWithRoute();
    $this->buildSubscriber('')->doAlterRoutes($collection);

    $this->assertSame(
      '/order-status/{uuid}',
      $collection->get('order_status_url.guest_order_status')->getPath()
    );
  }

  /**
   * @covers ::alterRoutes
   */
  public function testLeadingAndTrailingSlashesAreStripped(): void {
    $collection = $this->collectionWithRoute();
    $this->buildSubscriber('/my-orders/')->doAlterRoutes($collection);

    $this->assertSame(
      '/my-orders/{uuid}',
      $collection->get('order_status_url.guest_order_status')->getPath()
    );
  }

  /**
   * @covers ::alterRoutes
   */
  public function testSubpathIsPreserved(): void {
    $collection = $this->collectionWithRoute();
    $this->buildSubscriber('guest/orders')->doAlterRoutes($collection);

    $this->assertSame(
      '/guest/orders/{uuid}',
      $collection->get('order_status_url.guest_order_status')->getPath()
    );
  }

  /**
   * @covers ::alterRoutes
   */
  public function testMissingRouteIsNoOp(): void {
    $empty_collection = new RouteCollection();
    // Should not throw even when the route is absent.
    $this->buildSubscriber('order-status')->doAlterRoutes($empty_collection);

    $this->assertNull($empty_collection->get('order_status_url.guest_order_status'));
  }

}
