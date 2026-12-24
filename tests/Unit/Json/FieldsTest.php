<?php

declare(strict_types=1);

namespace Permit\Tests\Unit\Json;

use Permit\Internal\Json\Fields;
use Permit\Internal\Json\InvalidReply;
use Permit\Internal\Json\Read;
use Permit\NotSet;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class FieldsTest extends TestCase
{
    private Fields $in;

    protected function setUp(): void
    {
        $this->in = new Fields((object) ['a' => 'x', 'none' => null, 'number' => 1], 'reply.user');
    }

    #[Test]
    public function returnsAFieldThatIsThere(): void
    {
        self::assertSame('x', $this->in->required('a', Read::string(...)));
        self::assertSame('x', $this->in->nullable('a', Read::string(...)));
        self::assertSame('x', $this->in->optional('a', Read::string(...)));
        self::assertSame('x', $this->in->orNotSet('a', Read::string(...)));
    }

    #[Test]
    public function returnsNullWhereItIsAllowed(): void
    {
        self::assertNull($this->in->nullable('none', Read::string(...)));
        self::assertNull($this->in->optional('none', Read::string(...)));
        self::assertNull($this->in->orNotSet('none', Read::string(...)));
    }

    #[Test]
    public function returnsWhatAMissingFieldMeans(): void
    {
        self::assertNull($this->in->optional('missing', Read::string(...)));
        self::assertSame(NotSet::Value, $this->in->orNotSet('missing', Read::string(...)));
    }

    #[Test]
    public function refusesAMissingField(): void
    {
        foreach ([$this->in->required(...), $this->in->nullable(...)] as $read) {
            try {
                $read('missing', Read::string(...));
                self::fail('A missing field was read.');
            } catch (InvalidReply $e) {
                self::assertSame('reply.user.missing is missing', $e->getMessage());
            }
        }
    }

    #[Test]
    public function refusesNullInARequiredField(): void
    {
        $this->expectExceptionObject(new InvalidReply('reply.user.none is null'));

        $this->in->required('none', Read::string(...));
    }

    #[Test]
    public function namesTheFieldThatHasAnotherType(): void
    {
        $this->expectExceptionObject(new InvalidReply('reply.user.number is not a text'));

        $this->in->optional('number', Read::string(...));
    }

    #[Test]
    public function readsAFieldWithANumberAsItsName(): void
    {
        $in = new Fields((object) ['12' => 'x'], 'reply');

        self::assertSame('x', $in->required('12', Read::string(...)));
    }
}
