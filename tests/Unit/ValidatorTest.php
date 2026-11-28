<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Etc\Validator;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function testRequiredAndEmailOk(): void
    {
        $r = Validator::validate(
            ['email' => 'a@b.co', 'role' => 'owner'],
            [
                'email' => 'required|email',
                'role' => 'required|in:owner,admin',
            ]
        );

        $this->assertTrue($r['ok']);
        $this->assertSame([], $r['errors']);
    }

    public function testRequiredMissing(): void
    {
        $r = Validator::validate([], ['plan_id' => 'required|int']);
        $this->assertFalse($r['ok']);
        $this->assertSame('required', $r['errors']['plan_id']);
    }

    public function testInRejectsUnknown(): void
    {
        $r = Validator::validate(
            ['driver' => 'bitcoin'],
            ['driver' => 'required|in:stripe,bank_transfer,cash']
        );
        $this->assertFalse($r['ok']);
        $this->assertSame('in', $r['errors']['driver']);
    }

    public function testMinMaxString(): void
    {
        $r = Validator::validate(
            ['code' => 'ab'],
            ['code' => 'required|string|min:3|max:8']
        );
        $this->assertFalse($r['ok']);
        $this->assertSame('min', $r['errors']['code']);
    }

    public function testIntAcceptsNumericString(): void
    {
        $r = Validator::validate(['id' => '12'], ['id' => 'required|int']);
        $this->assertTrue($r['ok']);
    }

    public function testOptionalFieldSkippedWhenAbsent(): void
    {
        $r = Validator::validate([], ['note' => 'string|max:40']);
        $this->assertTrue($r['ok']);
    }

    public function testArrayRulesForm(): void
    {
        $r = Validator::validate(
            ['currency' => 'RON'],
            ['currency' => ['required', 'string', 'in:RON,EUR,USD']]
        );
        $this->assertTrue($r['ok']);
    }
}
