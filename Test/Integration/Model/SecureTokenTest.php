<?php
/**
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Open Software License (OSL 3.0)
 * that is provided with Magento in the file LICENSE.txt.
 * It is also available through the world-wide-web at this URL:
 * http://opensource.org/licenses/osl-3.0.php
 *
 * Copyright © 2020 MultiSafepay, Inc. All rights reserved.
 * See DISCLAIMER.md for disclaimer details.
 *
 */

declare(strict_types=1);

namespace MultiSafepay\ConnectCore\Test\Integration\Model;

use Exception;
use InvalidArgumentException;
use Magento\Framework\Encryption\Encryptor;
use MultiSafepay\ConnectCore\Model\SecureToken;
use MultiSafepay\ConnectCore\Test\Integration\AbstractTestCase;

class SecureTokenTest extends AbstractTestCase
{
    private const TEST_ORIGINAL_VALUE = 'test_original_value';
    private const TEST_SHORT_VALUE = 'short_value';

    /**
     * @var SecureToken
     */
    private $secureToken;

    /**
     * {@inheritdoc}
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->secureToken = $this->getObjectManager()->create(SecureToken::class);
    }

    /**
     * @magentoConfigFixture default_store multisafepay/general/test_api_key testkey
     * @magentoConfigFixture default_store multisafepay/general/mode 0
     */
    public function testGenerateTokenWithApiTokenSet(): void
    {
        $token = $this->secureToken->generate(self::TEST_ORIGINAL_VALUE);

        self::assertStringStartsWith(SecureToken::TOKEN_PREFIX, $token);
        self::assertSame($token, $this->secureToken->generate(self::TEST_ORIGINAL_VALUE));

        $this->expectExceptionMessage('Original value param can\'t be empty');
        $this->expectException(InvalidArgumentException::class);

        self::assertNotEmpty($this->secureToken->generate(''));
    }

    /**
     * @throws Exception
     */
    public function testGenerateTokenWithoutApiToken(): void
    {
        $this->expectExceptionMessage('No API key configured');
        $this->expectException(InvalidArgumentException::class);

        $this->secureToken->generate(self::TEST_ORIGINAL_VALUE);
    }

    /**
     * @magentoConfigFixture default_store multisafepay/general/test_api_key testkey
     * @magentoConfigFixture default_store multisafepay/general/mode 0
     */
    public function testValidateToken(): void
    {
        $token = $this->secureToken->generate(self::TEST_ORIGINAL_VALUE);

        self::assertTrue($this->secureToken->validate(self::TEST_ORIGINAL_VALUE, $token));
    }

    /**
     * Values sharing their first 16 characters must not share a token
     *
     * @magentoConfigFixture default_store multisafepay/general/test_api_key testkey
     * @magentoConfigFixture default_store multisafepay/general/mode 0
     */
    public function testTokenIsBoundToTheFullValue(): void
    {
        $token = $this->secureToken->generate(self::TEST_ORIGINAL_VALUE);

        self::assertFalse($this->secureToken->validate('test_original_value_2', $token));
        self::assertNotSame($token, $this->secureToken->generate('test_original_value_2'));
    }

    /**
     * @magentoConfigFixture default_store multisafepay/general/test_api_key testkey_2
     * @magentoConfigFixture default_store multisafepay/general/mode 0
     */
    public function testValidateTokenWithDifferentApiKey(): void
    {
        // Valid v2 token for the same value, but computed with another API key than the configured one (testkey_2)
        $token = SecureToken::TOKEN_PREFIX
            . hash_hmac('sha256', 'multisafepay_secure_token_v2|' . self::TEST_ORIGINAL_VALUE, 'testkey');

        self::assertFalse($this->secureToken->validate(self::TEST_ORIGINAL_VALUE, $token));
    }

    /**
     * Tokens issued by versions <= 3.21.1 stay valid for values not affected by the salt truncation
     *
     * @magentoConfigFixture default_store multisafepay/general/test_api_key testkey
     * @magentoConfigFixture default_store multisafepay/general/mode 0
     */
    public function testLegacyTokenIsAcceptedForShortValues(): void
    {
        $legacyToken = $this->generateLegacyToken('testkey', self::TEST_SHORT_VALUE);

        self::assertTrue($this->secureToken->validate(self::TEST_SHORT_VALUE, $legacyToken));
        self::assertFalse($this->secureToken->validate('other_value', $legacyToken));
    }

    /**
     * Legacy tokens are never accepted for values of 16 characters or more, as they only depend on the first 16
     *
     * @magentoConfigFixture default_store multisafepay/general/test_api_key testkey
     * @magentoConfigFixture default_store multisafepay/general/mode 0
     */
    public function testLegacyTokenIsRejectedForLongValues(): void
    {
        $legacyToken = $this->generateLegacyToken('testkey', self::TEST_ORIGINAL_VALUE);

        self::assertFalse($this->secureToken->validate(self::TEST_ORIGINAL_VALUE, $legacyToken));
        self::assertFalse($this->secureToken->validate('test_original_value_2', $legacyToken));
    }

    /**
     * A legacy token of a longer value shares its salt with the 16 character value it starts with
     * (and vice versa), so it must not validate across them.
     *
     * @magentoConfigFixture default_store multisafepay/general/test_api_key testkey
     * @magentoConfigFixture default_store multisafepay/general/mode 0
     */
    public function testLegacyTokenCannotBeReplayedBetweenLongAndSixteenCharacterValues(): void
    {
        $sixteenCharacterValue = '1234567890123456';
        $longValue = '1234567890123456-extra';

        self::assertSame(
            $this->generateLegacyToken('testkey', $sixteenCharacterValue),
            $this->generateLegacyToken('testkey', $longValue)
        );

        $legacyToken = $this->generateLegacyToken('testkey', $longValue);

        self::assertFalse($this->secureToken->validate($sixteenCharacterValue, $legacyToken));
        self::assertFalse($this->secureToken->validate($longValue, $legacyToken));
    }

    /**
     * @param string $apiKey
     * @param string $value
     * @return string
     */
    private function generateLegacyToken(string $apiKey, string $value): string
    {
        $encryptor = $this->getObjectManager()->get(Encryptor::class);

        return explode(':', $encryptor->getHash($apiKey, $value))[0];
    }
}
