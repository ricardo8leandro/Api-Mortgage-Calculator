<?php
namespace MCA\Tests;

use Brain\Monkey;

if (class_exists('\PHPUnit\Framework\TestCase')) {
    abstract class BaseTestCase extends \PHPUnit\Framework\TestCase {}
} elseif (class_exists('\WP_UnitTestCase')) {
    abstract class BaseTestCase extends \WP_UnitTestCase {}
} else {
    abstract class BaseTestCase {}
}

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        $parent = get_parent_class($this);
        if ($parent && method_exists($parent, 'setUp')) {
            parent::setUp();
        }
        Monkey\setUp();
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        $parent = get_parent_class($this);
        if ($parent && method_exists($parent, 'tearDown')) {
            parent::tearDown();
        }
    }
}