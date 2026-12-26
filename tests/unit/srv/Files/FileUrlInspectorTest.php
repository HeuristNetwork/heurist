<?php
declare(strict_types=1);

namespace Heurist\Tests\Files;

use Heurist\Files\FileUrlInspector;
use PHPUnit\Framework\TestCase;

final class FileUrlInspectorTest extends TestCase
{
    public function testOnlyGloballyRoutableAddressesAreAccepted(): void
    {
        foreach(array('8.8.8.8', '1.1.1.1', '2606:4700:4700::1111') as $address){
            self::assertTrue(FileUrlInspector::isPublicIp($address), $address.' should be public');
        }
    }

    public function testPrivateAndSpecialPurposeAddressesAreRejected(): void
    {
        foreach(array(
            '127.0.0.1',
            '10.0.0.1',
            '172.16.0.1',
            '192.168.1.1',
            '169.254.169.254',
            '100.64.0.1',
            '0.0.0.0',
            '::1',
            '::',
            'fc00::1',
            'fe80::1',
            '2001:db8::1',
            '2002:7f00:0001::1',
            '2001:0000::1'
        ) as $address){
            self::assertFalse(FileUrlInspector::isPublicIp($address), $address.' must not be public');
        }
    }
}
