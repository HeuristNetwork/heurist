<?php
declare(strict_types=1);

namespace Heurist\Tests\Files;

use Heurist\Files\FileUrlInspector;
use hserv\utilities\USafeRemoteRequest;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(FileUrlInspector::class)]
#[CoversClass(USafeRemoteRequest::class)]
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
            '192.0.2.1',
            '198.18.0.1',
            '0.0.0.0',
            '::1',
            '::',
            'fc00::1',
            'fe80::1',
            '2001:db8::1',
            '2001:20::1',
            '3fff::1',
            '3fff:f000::1',
            '2002:7f00:0001::1',
            '2001:0000::1'
        ) as $address){
            self::assertFalse(FileUrlInspector::isPublicIp($address), $address.' must not be public');
        }
    }

    public function testRemoteFetchRejectsLoopbackAndMetadataAddresses(): void
    {
        foreach(array('http://127.0.0.1/', 'http://169.254.169.254/latest/meta-data/', 'http://[::1]/', 'http://localhost/') as $url){
            $response = USafeRemoteRequest::fetch($url);
            self::assertFalse($response['data'], $url.' must not be fetched');
            self::assertSame(0, $response['status']);
        }
    }

    public function testRemoteFetchRejectsNonHttpSchemes(): void
    {
        $response = USafeRemoteRequest::fetch('file:///etc/passwd');
        self::assertFalse($response['data']);
        self::assertSame(0, $response['status']);
    }
}
