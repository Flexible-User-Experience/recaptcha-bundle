<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\Tests\IpResolver;

use FlexibleUx\RecaptchaBundle\IpResolver\RequestIpResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class RequestIpResolverTest extends TestCase
{
    public function testItIsTheAddressOfTheCurrentRequest(): void
    {
        $requestStack = new RequestStack();
        $requestStack->push(Request::create('/contact', server: ['REMOTE_ADDR' => '203.0.113.7']));

        self::assertSame('203.0.113.7', (new RequestIpResolver($requestStack))->resolveIp());
    }

    public function testThereIsNoneOutsideARequest(): void
    {
        self::assertNull((new RequestIpResolver(new RequestStack()))->resolveIp());
    }
}
