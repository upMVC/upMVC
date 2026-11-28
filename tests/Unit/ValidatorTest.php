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

    public function testNumericStringMinMaxComparesValueNotLength(): void
    {
        $tooBig = Validator::validate(['amount' => '99999'], ['amount' => 'required|int|max:10']);
        $this->assertFalse($tooBig['ok']);
        $this->assertSame('max', $tooBig['errors']['amount']);

        $validMin = Validator::validate(['amount' => '100'], ['amount' => 'required|int|min:10']);
        $this->assertTrue($validMin['ok']);
    }

    public function testFloatMinMaxPreservesDecimals(): void
    {
        $tooSmall = Validator::validate(['price' => 0.4], ['price' => 'required|float|min:0.5']);
        $this->assertFalse($tooSmall['ok']);
        $this->assertSame('min', $tooSmall['errors']['price']);

        $ok = Validator::validate(['price' => '99.99'], ['price' => 'required|float|min:0.5|max:99.99']);
        $this->assertTrue($ok['ok']);

        $tooLarge = Validator::validate(['price' => '100.00'], ['price' => 'required|float|max:99.99']);
        $this->assertFalse($tooLarge['ok']);
        $this->assertSame('max', $tooLarge['errors']['price']);
    }

    public function testUnknownRuleThrowsFailClosed(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Validator::validate(['id' => 1], ['id' => 'required|integer']);
    }
}
