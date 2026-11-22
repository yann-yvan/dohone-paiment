<?php


namespace Dohone\Tests;


use Dohone\DohonePayServiceProvider;

abstract class TestCase extends \Orchestra\Testbench\TestCase
{
    protected function getPackageProviders($app)
    {
        return [DohonePayServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app)
    {
        $app['config']->set('cache.default', 'array');
        $app['config']->set('dohone.apiUrl', 'https://dohone.test/api-exchange/sandbox');
        $app['config']->set('dohone.apiUsername', 'test-login');
        $app['config']->set('dohone.apiPassword', 'test-password');
        $app['config']->set('dohone.payOutHashCode', '20E16B94120019CA879');
        $app['config']->set('dohone.payOutNotifyPage', 'https://shop.test/dohone/payout');
    }
}
