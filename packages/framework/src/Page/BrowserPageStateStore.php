<?php

declare(strict_types=1);

namespace Atom\Page;

use Atom\Http\HttpException;
use InvalidArgumentException;
use RuntimeException;

final readonly class BrowserPageStateStore implements PageStateStoreInterface
{
    private string $key;

    public function __construct(#[\SensitiveParameter] string $key, private bool $encrypt = false)
    {
        if (strlen($key) !== 32) {
            throw new InvalidArgumentException("Page state requires a 32-byte key.");
        }
        if ($encrypt && !extension_loaded("openssl")) {
            throw new RuntimeException("Encrypted page state requires ext-openssl.");
        }
        $this->key = hash_hkdf("sha256", $key, 32, $encrypt ? "atom.state.e1" : "atom.state.s1");
    }

    public function save(string $scope, string $state): string
    {
        if (!$this->encrypt) {
            return "s1." . $this->mac($scope, $state) . "." . $state;
        }

        $nonce = random_bytes(12);
        $ciphertext = openssl_encrypt($state, "aes-256-gcm", $this->key, OPENSSL_RAW_DATA, $nonce, $tag, $scope, 16);
        if ($ciphertext === false) {
            throw new RuntimeException("Cannot encrypt page state.");
        }
        return "e1." . $this->encode($nonce . $tag . $ciphertext);
    }

    public function load(string $scope, string $token): string
    {
        if (!$this->encrypt) {
            $parts = explode(".", $token, 3);
            if (count($parts) === 3 && $parts[0] === "s1" && hash_equals($this->mac($scope, $parts[2]), $parts[1])) {
                return $parts[2];
            }
        } elseif (str_starts_with($token, "e1.")) {
            $bytes = $this->decode(substr($token, 3));
            if (strlen($bytes) >= 28) {
                $state = openssl_decrypt(substr($bytes, 28), "aes-256-gcm", $this->key, OPENSSL_RAW_DATA,
                    substr($bytes, 0, 12), substr($bytes, 12, 16), $scope);
                if ($state !== false) {
                    return $state;
                }
            }
        }
        throw new HttpException(400, "Invalid page state. Reload the page.");
    }

    private function mac(string $scope, string $body): string
    {
        return $this->encode(hash_hmac("sha256", pack("N", strlen($scope)) . $scope . $body, $this->key, true));
    }

    private function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), "+/", "-_"), "=");
    }

    private function decode(string $value): string
    {
        $bytes = base64_decode(strtr($value, "-_", "+/"), true);
        if ($bytes === false || $this->encode($bytes) !== $value) {
            throw new HttpException(400, "Invalid page state. Reload the page.");
        }
        return $bytes;
    }
}
