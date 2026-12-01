<?php

declare(strict_types=1);

namespace Dbp\Relay\EsignBundle\Tests\Api;

use Dbp\Relay\BasePersonBundle\API\PersonProviderInterface;
use Dbp\Relay\BasePersonBundle\Entity\Person;
use Dbp\Relay\CoreBundle\Exception\ApiError;
use Dbp\Relay\CoreBundle\Rest\Options;
use Dbp\Relay\EsignBundle\Api\Utils;
use Dbp\Relay\EsignBundle\Configuration\AdvancedProfile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class UtilsTest extends TestCase
{
    #[TestWith([null, true, 'John Doe'])]
    #[TestWith(['', false, 'John Doe'])]
    #[TestWith([" \t", true, 'John Doe'])]
    #[TestWith(['MSc', true, 'John Doe, MSc'])]
    #[TestWith(['MSc', false, "John Doe,\nMSc"])]
    public function testGetSignerName(?string $title, bool $titleInline, string $expectedName): void
    {
        $person = new Person();
        $person->setGivenName('John');
        $person->setFamilyName('Doe');
        $person->setLocalDataValue('title', $title);

        $personProvider = $this->createMock(PersonProviderInterface::class);
        $personProvider->expects($this->once())
            ->method('getCurrentPerson')
            ->with([Options::LOCAL_DATA_ATTRIBUTES => ['title']])
            ->willReturn($person);

        $profile = new AdvancedProfile([
            'include_username' => true,
            'title_inline' => $titleInline,
        ]);

        $this->assertSame($expectedName, Utils::getSignerName($personProvider, $profile));
    }

    public function testUserText()
    {
        $res = Utils::parseUserText('[]');
        $this->assertSame($res, []);
        $res = Utils::parseUserText('[{"description": "desc", "value": "val"}]');
        $this->assertCount(1, $res);
        $this->assertSame($res[0]->getDescription(), 'desc');
        $this->assertSame($res[0]->getValue(), 'val');
    }

    public static function invalidUserText()
    {
        return [['nope'], [''], ['[{}]'], ['[0]']];
    }

    #[DataProvider('invalidUserText')]
    public function testUserTextInvalid(string $input)
    {
        $this->expectException(ApiError::class);
        Utils::parseUserText($input);
    }

    public function testParsePage()
    {
        $this->assertSame('new', Utils::parsePage('new'));
        $this->assertSame(3, Utils::parsePage('3'));
        $this->assertSame(3, Utils::parsePage(3));
    }

    public static function invalidPage()
    {
        return [['nope'], [''], ['1.5'], ['NEW']];
    }

    #[DataProvider('invalidPage')]
    public function testParsePageInvalid(string $input)
    {
        $this->expectException(BadRequestHttpException::class);
        Utils::parsePage($input);
    }

    public function testGenerateSignedFileName()
    {
        $this->assertSame('foo-sig.pdf', Utils::generateSignedFileName('foo.pdf'));
        $this->assertSame('-sig.pdf', Utils::generateSignedFileName('.pdf'));
        $this->assertSame('-sig.pdf', Utils::generateSignedFileName('-sig.pdf'));
        $this->assertSame('-sig', Utils::generateSignedFileName(''));
        $this->assertSame('foo.tar-sig.gz', Utils::generateSignedFileName('foo.tar.gz'));
        $this->assertSame('foo-sig.sig', Utils::generateSignedFileName('foo.sig'));
    }

    public function testGetDataURI()
    {
        $this->assertSame('data:text/plain;base64,Zm9vYmFy', Utils::getDataURI('foobar', 'text/plain'));
    }
}
