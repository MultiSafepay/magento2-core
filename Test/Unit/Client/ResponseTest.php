<?php
/**
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Open Software License (OSL 3.0)
 * that is provided with Magento in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://opensource.org/licenses/osl-3.0.php
 *
 * See DISCLAIMER.md for disclaimer details.
 */

declare(strict_types=1);

namespace MultiSafepay\ConnectCore\Test\Unit\Client;

use InvalidArgumentException;
use MultiSafepay\ConnectCore\Client\Response;
use PHPUnit\Framework\TestCase;

class ResponseTest extends TestCase
{
    /**
     * @return array
     */
    public function protocolProvider(): array
    {
        return [
            'HTTP/1.1' => ['HTTP/1.1', '1.1'],
            'HTTP/1.0' => ['HTTP/1.0', '1.0'],
            'HTTP/2' => ['HTTP/2', '2'],
            'HTTP/3' => ['HTTP/3', '3'],
        ];
    }

    /**
     * @dataProvider protocolProvider
     *
     * @param string $protocol
     * @param string $expectedVersion
     */
    public function testFromStringParsesVersionAndMessage(string $protocol, string $expectedVersion): void
    {
        $raw = $protocol . " 200 OK\r\nContent-Type: application/json\r\n\r\n{\"success\":true}";

        $result = (new Response())->fromString($raw);

        $this->assertSame($expectedVersion, $result['http_version']);
        $this->assertSame(200, $result['status_code']);
        $this->assertSame('OK', $result['message']);
        $this->assertSame('{"success":true}', $result['body']);
        $this->assertSame('application/json', $result['headers']['content-type']);
    }

    public function testFromStringWithoutReasonPhraseReturnsEmptyMessage(): void
    {
        $result = (new Response())->fromString("HTTP/2 200\r\n\r\n");

        $this->assertSame('2', $result['http_version']);
        $this->assertSame('', $result['message']);
    }

    public function testFromStringThrowsOnInvalidStatusLine(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unable to determine the HTTP version of the response');

        (new Response())->fromString('');
    }

    public function testFromStringWithMultiWordReasonPhrase(): void
    {
        $result = (new Response())->fromString("HTTP/1.1 404 Not Found\r\n\r\n");

        $this->assertSame('1.1', $result['http_version']);
        $this->assertSame(404, $result['status_code']);
        $this->assertSame('Not Found', $result['message']);
    }
}
