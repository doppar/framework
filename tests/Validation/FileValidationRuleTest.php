<?php

namespace Tests\Validation;

use Tests\Support\MockContainer;
use Phaseolies\Translation\Translator;
use Phaseolies\Translation\FileLoader;
use Phaseolies\Support\Validation\Sanitizer;
use Phaseolies\DI\Container;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;

#[AllowMockObjectsWithoutExpectations]
class FileValidationRuleTest extends TestCase
{
    private const PDF_BYTES = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";

    private string $tmpDir;

    protected function setUp(): void
    {
        parent::setUp();

        // Bind onto the same container instance we activate — bindings are
        // per-instance now (see [[ArchNotes]] in DI/Container.php).
        $container = new MockContainer();
        Container::setInstance($container);
        $container->bind('translator', function () {
            $loader = $this->createMock(FileLoader::class);
            return new Translator($loader, 'en');
        });

        $this->tmpDir = sys_get_temp_dir() . '/doppar_mimes_test_' . uniqid();
        mkdir($this->tmpDir, 0755, true);

        $_FILES = [];
    }

    protected function tearDown(): void
    {
        $_FILES = [];

        foreach (glob($this->tmpDir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->tmpDir);

        Container::forgetInstance();
        parent::tearDown();
    }

    private function registerUploadedFile(
        string $field,
        string $contents,
        string $claimedName = 'upload',
        string $claimedType = 'application/octet-stream',
        int $error = UPLOAD_ERR_OK
    ): void {
        $path = $this->tmpDir . '/' . bin2hex(random_bytes(8));
        file_put_contents($path, $contents);

        $_FILES[$field] = [
            'name' => $claimedName,
            'type' => $claimedType,
            'tmp_name' => $path,
            'error' => $error,
            'size' => filesize($path),
        ];
    }

    private function passes(array $rules): bool
    {
        return (new Sanitizer([], $rules))->validate();
    }

    public function testMimesRejectsScriptPayloadDisguisedWithAnAllowedExtension(): void
    {
        $this->registerUploadedFile('file', '<?php system($_GET["c"]); ?>', 'shell.pdf', 'application/pdf');

        $this->assertFalse($this->passes(['file' => 'mimes:pdf,doc']));
    }

    public function testMimesRejectsScriptPayloadEvenWithSpoofedClientContentType(): void
    {
        // The client Content-Type header is attacker-controlled; this proves
        // the rule doesn't fall back to trusting it.
        $this->registerUploadedFile('file', '<?php system($_GET["c"]); ?>', 'shell.pdf', 'application/pdf');

        $this->assertFalse($this->passes(['file' => 'mimes:pdf']));
    }

    public function testMimesAcceptsRealContentMatchingAnAllowedExtension(): void
    {
        $this->registerUploadedFile('file', self::PDF_BYTES, 'contract.pdf', 'application/pdf');

        $this->assertTrue($this->passes(['file' => 'mimes:pdf,doc']));
    }

    public function testMimesRejectsRealContentNotMatchingAnyAllowedExtension(): void
    {
        $this->registerUploadedFile('file', 'just plain text', 'notes.txt', 'text/plain');

        $this->assertFalse($this->passes(['file' => 'mimes:pdf,doc']));
    }

    public function testMimesAcceptsRealImageContentRegardlessOfClaimedContentType(): void
    {
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $this->registerUploadedFile('file', $pngBytes, 'photo.jpg', 'application/octet-stream');

        $this->assertTrue($this->passes(['file' => 'mimes:jpg,jpeg,png']));
    }

    public function testMimesIsCaseInsensitiveForTheAllowedExtensionList(): void
    {
        $this->registerUploadedFile('file', self::PDF_BYTES, 'contract.PDF', 'application/pdf');

        $this->assertTrue($this->passes(['file' => 'mimes:PDF']));
    }

    public function testMimesCombinesWithRequiredAndRejectsWhenNoFileIsUploaded(): void
    {
        $_FILES = [];

        $this->assertFalse($this->passes(['file' => 'required|mimes:pdf']));
    }

    public function testImageRuleStillRejectsScriptPayloadDisguisedAsImage(): void
    {
        $this->registerUploadedFile('file', '<?php system($_GET["c"]); ?>', 'avatar.jpg', 'image/jpeg');

        $this->assertFalse($this->passes(['file' => 'image']));
    }

    private function errors(array $data, array $rules): array
    {
        $sanitizer = new Sanitizer($data, $rules);
        $sanitizer->validate();

        return $sanitizer->errors()['errors'];
    }

    private function registerUploadedFiles(string $field, array $contents): void
    {
        $files = [];

        foreach ($contents as $index => $content) {
            $this->registerUploadedFile($field, $content);

            foreach ($_FILES[$field] as $key => $value) {
                $files[$key][$index] = $value;
            }
        }

        $_FILES[$field] = $files;
    }

    private function png(int $width = 1, int $height = 1): string
    {
        return "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . pack('NN', $width, $height) . "\x08\x02\0\0\0\0\0\0\0";
    }

    public function testAnUploadDoesNotSwitchOffTheRulesOfAValueField(): void
    {
        $this->registerUploadedFile('email', 'x');
        $this->registerUploadedFile('role', 'x');

        $errors = $this->errors(
            ['email' => 'nope', 'role' => 'admin'],
            ['email' => 'required|email', 'role' => 'required|in:user,editor']
        );

        $this->assertSame(['email', 'role'], array_keys($errors));
    }

    public function testAnUploadDoesNotSatisfyARequiredValueField(): void
    {
        $this->registerUploadedFile('email', 'x');

        $this->assertFalse($this->passes(['email' => 'required|email']));
    }

    public function testAValueSentNextToAnUploadIsStillCheckedWhenTheRulesFitBoth(): void
    {
        $this->registerUploadedFile('bio', 'x');

        $this->assertTrue($this->passes(['bio' => 'required|max:5']));
        $this->assertSame([], $this->errors(['bio' => 'short'], ['bio' => 'required|max:5']));
        $this->assertArrayHasKey('bio', $this->errors(['bio' => 'far too long'], ['bio' => 'required|max:5']));
    }

    public function testAValueDoesNotSatisfyAFileField(): void
    {
        $this->assertArrayHasKey('photo', $this->errors(['photo' => 'text'], ['photo' => 'required|image']));
        $this->assertArrayHasKey('photo', $this->errors(['photo' => 'text'], ['photo' => 'max:2M']));
        $this->assertSame([], $this->errors(['photo' => ''], ['photo' => 'null|image|max:2M']));
    }

    public function testAnUploadRefusedByPhpFailsValidation(): void
    {
        foreach (['required', 'required|max:2M', 'null|image|mimes:png', 'dimensions:max_width=10'] as $rules) {
            $_FILES['photo'] = [
                'name' => 'big.png', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE, 'size' => 0,
            ];

            $this->assertSame(
                ['photo' => ['The Photo failed to upload.']],
                $this->errors([], ['photo' => $rules]),
                $rules
            );
        }
    }

    public function testMaxWithoutAUnitIsInKilobytes(): void
    {
        $this->registerUploadedFile('photo', str_repeat('a', 2048));

        $this->assertTrue($this->passes(['photo' => 'required|max:2']));
        $this->assertFalse($this->passes(['photo' => 'required|max:1']));
        $this->assertFalse($this->passes(['photo' => 'required|max:2047B']));
    }

    public function testEveryFileOfAMultipleUploadIsValidated(): void
    {
        $this->registerUploadedFiles('photos', [$this->png(), $this->png()]);
        $this->assertTrue($this->passes(['photos' => 'required|array|image|mimes:png|max:2M']));

        $this->registerUploadedFiles('photos', [$this->png(), 'not an image']);
        $this->assertFalse($this->passes(['photos' => 'required|image']));
        $this->assertFalse($this->passes(['photos' => 'required|mimes:png']));
    }

    public function testAnEmptyMultipleUploadIsNotAnUpload(): void
    {
        $_FILES['photos'] = [
            'name' => [''], 'type' => [''], 'tmp_name' => [''], 'error' => [UPLOAD_ERR_NO_FILE], 'size' => [0],
        ];

        $this->assertFalse($this->passes(['photos' => 'required|image']));
        $this->assertTrue($this->passes(['photos' => 'null|image']));
    }

    public function testArrayRuleRejectsASingleUpload(): void
    {
        $this->registerUploadedFile('photos', $this->png());

        $this->assertFalse($this->passes(['photos' => 'required|array|image']));
    }

    public function testDimensionsChecksImagesAndRejectsOtherFiles(): void
    {
        $this->registerUploadedFile('photo', $this->png(20, 10));
        $this->assertTrue($this->passes(['photo' => 'dimensions:max_width=20,max_height=10']));
        $this->assertFalse($this->passes(['photo' => 'dimensions:max_width=19']));

        $this->registerUploadedFile('photo', 'not an image');
        $this->assertFalse($this->passes(['photo' => 'dimensions:max_width=100']));
    }
}
