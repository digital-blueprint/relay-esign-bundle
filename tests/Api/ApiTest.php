<?php

declare(strict_types=1);

namespace Dbp\Relay\EsignBundle\Tests\Api;

use Dbp\Relay\BasePersonBundle\API\PersonProviderInterface;
use Dbp\Relay\BasePersonBundle\Entity\Person;
use Dbp\Relay\EsignBundle\Api\AdvancedlySignedDocument;
use Dbp\Relay\EsignBundle\Api\CreateAdvancedlySignedDocumentAction;
use Dbp\Relay\EsignBundle\Api\CreateQualifiedBatchSigningRequestAction;
use Dbp\Relay\EsignBundle\Api\CreateQualifiedSigningRequestAction;
use Dbp\Relay\EsignBundle\Api\QualifiedSigningRequest;
use Dbp\Relay\EsignBundle\Authorization\AuthorizationService;
use Dbp\Relay\EsignBundle\Configuration\BundleConfig;
use Dbp\Relay\EsignBundle\PdfAsApi\PdfAsApi;
use Dbp\Relay\EsignBundle\PdfAsApi\SigningRequest;
use Dbp\Relay\EsignBundle\PdfAsApi\SigningResponse;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;

class ApiTest extends TestCase
{
    private array $tempFiles = [];
    private BundleConfig $config;

    public function setUp(): void
    {
        $config = [
            'qualified_signature' => [
                'server_url' => 'https://sig.tugraz.at/pdf-as-web',
                'profiles' => [
                    [
                        'name' => 'some-profile',
                        'profile_id' => 'ID',
                    ],
                    [
                        'name' => 'legacy',
                        'role' => 'SYMFONY_ROLE',
                        'profile_id' => 'ID',
                    ],
                ],
            ],
            'advanced_signature' => [
                'server_url' => 'https://sig.tugraz.at/pdf-as-web',
                'profiles' => [
                    [
                        'name' => 'official',
                        'profile_id' => 'ID',
                        'key_id' => 'key',
                        'include_username' => true,
                        'title_inline' => true,
                        'language' => 'de',
                    ],
                ],
            ],
            'authorization' => [
                'roles' => [
                    'ROLE_SIGNER' => 'user.get("HAS_ROLE_SIGNER")',
                    'ROLE_VERIFIER' => 'user.get("HAS_ROLE_VERIFIER")',
                ],
                'resource_permissions' => [
                    'ROLE_PROFILE_SIGNER' => 'resource.getName() in user.get("ALLOWED_PROFILES")',
                ],
            ],
        ];
        $this->config = new BundleConfig($config);
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_string($path) && file_exists($path)) {
                @unlink($path);
            }
        }
        $this->tempFiles = [];
    }

    #[TestWith([null, 'John Doe'])]
    #[TestWith(['', 'John Doe'])]
    #[TestWith([" \t", 'John Doe'])]
    #[TestWith(['MSc', 'John Doe, MSc'])]
    public function testAdvancedlySignedDocumentsSingleFile(?string $title, string $expectedSignerName): void
    {
        $request = new Request();
        $request->query->set('profile', 'official');
        $file = $this->createUploadedFile('single.pdf');
        $request->files->set('file', $file);

        $api = $this->createMock(PdfAsApi::class);
        $api->expects($this->once())
            ->method('advancedlySignPdf')
            ->with($this->callback(static fn (SigningRequest $request): bool => $request->getSystemText()['name']->getValue() === $expectedSignerName))
            ->willReturn(new SigningResponse('signed', 0, 0, null));

        $dummyPerson = new Person();
        $dummyPerson->setGivenName('John');
        $dummyPerson->setFamilyName('Doe');
        $dummyPerson->setLocalDataValue('title', $title);
        $personProvider = $this->createMock(PersonProviderInterface::class);
        $personProvider->expects($this->atLeast(1))
            ->method('getCurrentPerson')
            ->willReturn($dummyPerson);

        $translator = $this->createMock(TranslatorInterface::class);
        $translator->expects($this->once())
            ->method('trans')
            ->willReturn('text');

        $auth = $this->createMock(AuthorizationService::class);
        $auth->expects($this->once())
            ->method('checkCanSign');
        $auth->expects($this->once())
            ->method('checkCanSignWithProfile')
            ->with('official');

        $action = new CreateAdvancedlySignedDocumentAction($api, $auth, $this->config, $translator, $personProvider);
        $result = $action($request);

        $this->assertInstanceOf(AdvancedlySignedDocument::class, $result);
        $this->assertStringStartsWith('data:application/pdf;base64,', $result->getContentUrl());
        $this->assertFalse(str_ends_with($result->getIdentifier(), '-0'));
    }

    public function testQualifiedSigningRequestSingleFile(): void
    {
        $request = new Request();
        $request->query->set('profile', 'official');
        $file = $this->createUploadedFile('single.pdf');
        $request->files->set('file', $file);

        $api = $this->createMock(PdfAsApi::class);
        $api->expects($this->once())
            ->method('createQualifiedSigningRequestRedirectUrl')
            ->willReturn('https://example.com/redirect');
        $api->expects($this->never())
            ->method('createQualifiedSigningRequestsRedirectUrl');

        $auth = $this->createMock(AuthorizationService::class);
        $auth->expects($this->once())
            ->method('checkCanSign');
        $auth->expects($this->once())
            ->method('checkCanSignWithProfile')
            ->with('official');

        $action = new CreateQualifiedSigningRequestAction($api, $auth);
        $result = $action($request);

        $this->assertInstanceOf(QualifiedSigningRequest::class, $result);
        $this->assertSame('https://example.com/redirect', $result->getUrl());
        $this->assertFalse(str_ends_with($result->getIdentifier(), '-0'));
    }

    public function testQualifiedSigningBatchRequest(): void
    {
        $request = new Request();
        $file1 = $this->createUploadedFile('first.pdf');
        $file2 = $this->createUploadedFile('second.pdf');
        $request->files->set('files', [$file1, $file2]);
        $request->request->set('requests', [
            json_encode(['profile' => 'official', 'x' => 10]),
            json_encode(['profile' => 'official', 'x' => 20]),
        ]);

        $api = $this->createMock(PdfAsApi::class);
        $api->expects($this->once())
            ->method('createQualifiedSigningRequestsRedirectUrl')
            ->willReturn('https://example.com/redirect');
        $api->expects($this->never())
            ->method('createQualifiedSigningRequestRedirectUrl');

        $auth = $this->createMock(AuthorizationService::class);
        $auth->expects($this->once())
            ->method('checkCanSign');
        $auth->expects($this->exactly(2))
            ->method('checkCanSignWithProfile')
            ->with('official');

        $action = new CreateQualifiedBatchSigningRequestAction($api, $auth);
        $result = $action($request);
        $this->assertSame('https://example.com/redirect', $result->getUrl());
    }

    public function testQualifiedSigningBatchRequestSingleObject(): void
    {
        $request = new Request();
        $file = $this->createUploadedFile('single.pdf');
        $request->files->set('files', [$file]);
        $request->request->set('requests', [json_encode(['profile' => 'official', 'x' => 10])]);

        $api = $this->createMock(PdfAsApi::class);
        $api->expects($this->once())
            ->method('createQualifiedSigningRequestsRedirectUrl')
            ->willReturn('https://example.com/redirect');

        $auth = $this->createMock(AuthorizationService::class);
        $auth->expects($this->once())
            ->method('checkCanSign');
        $auth->expects($this->once())
            ->method('checkCanSignWithProfile')
            ->with('official');

        $action = new CreateQualifiedBatchSigningRequestAction($api, $auth);
        $result = $action($request);
        $this->assertSame('https://example.com/redirect', $result->getUrl());
    }

    public function testQualifiedSigningBatchRequestNewPage(): void
    {
        $request = new Request();
        $file = $this->createUploadedFile('single.pdf');
        $request->files->set('files', [$file]);
        $request->request->set('requests', [json_encode(['profile' => 'official', 'page' => 'new'])]);

        $api = $this->createMock(PdfAsApi::class);
        $api->expects($this->once())
            ->method('createQualifiedSigningRequestsRedirectUrl')
            ->with($this->anything(), $this->callback(function (array $requests) {
                return $requests[0]->getSignatureBlockPosition()->toPdfAsFormat() === 'p:new';
            }))
            ->willReturn('https://example.com/redirect');

        $auth = $this->createMock(AuthorizationService::class);

        $action = new CreateQualifiedBatchSigningRequestAction($api, $auth);
        $result = $action($request);
        $this->assertSame('https://example.com/redirect', $result->getUrl());
    }

    public function testAdvancedlySignedDocumentsNewPage(): void
    {
        $request = new Request();
        $request->query->set('profile', 'official');
        $request->request->set('page', 'new');
        $request->files->set('file', $this->createUploadedFile('single.pdf'));

        $api = $this->createMock(PdfAsApi::class);
        $api->expects($this->once())
            ->method('advancedlySignPdf')
            ->with($this->callback(function ($signingRequest) {
                return $signingRequest->getSignatureBlockPosition()->toPdfAsFormat() === 'p:new';
            }))
            ->willReturn(new SigningResponse('signed', 0, 0, null));

        $dummyPerson = new Person();
        $dummyPerson->setGivenName('John');
        $dummyPerson->setFamilyName('Doe');
        $personProvider = $this->createMock(PersonProviderInterface::class);
        $personProvider->method('getCurrentPerson')->willReturn($dummyPerson);
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturn('text');
        $auth = $this->createMock(AuthorizationService::class);

        $action = new CreateAdvancedlySignedDocumentAction($api, $auth, $this->config, $translator, $personProvider);
        $this->assertInstanceOf(AdvancedlySignedDocument::class, $action($request));
    }

    private function createUploadedFile(string $name, string $content = "%PDF-1.4\n%PDF\n"): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'esign');
        if ($path === false) {
            throw new \RuntimeException('Failed to create temp file');
        }
        $this->tempFiles[] = $path;
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, 'application/pdf', null, true);
    }
}
