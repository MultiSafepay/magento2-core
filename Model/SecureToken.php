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

namespace MultiSafepay\ConnectCore\Model;

use Exception;
use InvalidArgumentException;
use Magento\Framework\Encryption\Encryptor;
use MultiSafepay\ConnectCore\Config\Config;

class SecureToken
{
    /**
     * Prefix identifying tokens generated with the HMAC (current) algorithm.
     */
    public const TOKEN_PREFIX = 'v2.';

    /**
     * Domain separation string used in the HMAC message.
     */
    private const HMAC_CONTEXT = 'multisafepay_secure_token_v2|';

    /**
     * Bytes of the salt that Argon2 effectively uses. Legacy tokens only depend on this many characters
     * of the original value (see Magento\Framework\Encryption\Encryptor::getArgonHash).
     */
    private const LEGACY_SALT_LENGTH = 16;

    /**
     * @var Encryptor
     */
    private $encryptor;

    /**
     * @var Config
     */
    private $config;

    /**
     * SecureToken constructor.
     *
     * @param Config $config
     * @param Encryptor $encryptor
     */
    public function __construct(
        Config $config,
        Encryptor $encryptor
    ) {
        $this->config = $config;
        $this->encryptor = $encryptor;
    }

    /**
     * Generate a token bound to the full original value (HMAC-SHA256 keyed with the API key)
     *
     * @param string $originalValue
     * @return string
     * @throws Exception
     */
    public function generate(string $originalValue): string
    {
        $apiKey = $this->getApiKey();

        if (empty($originalValue)) {
            throw new InvalidArgumentException('Original value param can\'t be empty');
        }

        return self::TOKEN_PREFIX . hash_hmac('sha256', self::HMAC_CONTEXT . $originalValue, $apiKey);
    }

    /**
     * @param string $originalValue
     * @param string $secureToken
     * @return bool
     * @throws Exception
     */
    public function validate(string $originalValue, string $secureToken): bool
    {
        if (strpos($secureToken, self::TOKEN_PREFIX) === 0) {
            return hash_equals($this->generate($originalValue), $secureToken);
        }

        // Legacy tokens only depend on the first 16 characters of the value. A value of exactly 16 characters shares
        // its salt with every longer value starting with the same 16 characters, so legacy tokens are only accepted
        // for values shorter than that.
        if (strlen($originalValue) >= self::LEGACY_SALT_LENGTH) {
            return false;
        }

        return hash_equals($this->generateLegacy($originalValue), $secureToken);
    }

    /**
     * Legacy algorithm (<= 3.21.1). Kept only to validate tokens already sent to MultiSafepay for orders in progress.
     *
     * @param string $originalValue
     * @return string
     * @throws Exception
     */
    private function generateLegacy(string $originalValue): string
    {
        $apiKey = $this->getApiKey();

        if (empty($originalValue)) {
            throw new InvalidArgumentException('Original value param can\'t be empty');
        }

        $hash = $this->encryptor->getHash($apiKey, $originalValue);
        $secureToken = explode(':', $hash);

        return (string) $secureToken[0];
    }

    /**
     * @return string
     * @throws Exception
     */
    private function getApiKey(): string
    {
        $apiKey = $this->config->getApiKey();

        if (empty($apiKey)) {
            throw new InvalidArgumentException('No API key configured');
        }

        return $apiKey;
    }
}
