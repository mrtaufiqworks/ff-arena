<?php

namespace Tests\Unit;

use App\Services\Crypto\AeadCipher;
use App\Services\Crypto\Fingerprinter;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CryptoTest extends TestCase
{
    #[Test] public function aead_round_trip_and_unique_nonces(): void
    {
        $c = AeadCipher::forPurpose('data');
        $a = $c->encrypt('950101-14-1234', 'aad');
        $b = $c->encrypt('950101-14-1234', 'aad');
        $this->assertNotSame($a, $b);
        $this->assertSame('950101-14-1234', $c->decrypt($a, 'aad'));
        $this->assertStringNotContainsString('950101', $a);
    }

    #[Test] public function tampering_and_wrong_aad_are_detected(): void
    {
        $c = AeadCipher::forPurpose('data');
        $t = $c->encrypt('secret', 'row-1');
        $this->expectException(\RuntimeException::class);
        $c->decrypt($t, 'row-2');
    }

    #[Test] public function fingerprints_are_keyed_and_purpose_separated(): void
    {
        $fp = new Fingerprinter;
        $mykad = $fp->mykad('050315141234');
        $this->assertNotSame(hash('sha256', '050315141234'), $mykad);
        $this->assertNotSame($mykad, $fp->spm('050315141234'));
        $this->assertSame($mykad, $fp->mykad('050315141234'));
        $this->assertSame(64, strlen($mykad));
    }

    #[Test] public function key_rotation_reads_old_ciphertext(): void
    {
        $old = new AeadCipher('d0', ['d0' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $tok = $old->encrypt('x');
        $new = new AeadCipher('d1', ['d1' => 'base64:'.base64_encode(str_repeat('b', 32)), 'd0' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $this->assertSame('x', $new->decrypt($tok));
        $this->assertTrue($new->needsRotation($tok));
    }
}
