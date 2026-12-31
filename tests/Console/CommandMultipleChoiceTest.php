<?php

namespace Tests\Unit\Console;

require_once __DIR__ . '/Support/CommandTestEnvironment.php';

use Phaseolies\Application;
use Phaseolies\Console\Schedule\Command;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Helper\HelperSet;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Unit\Console\Support\CommandTestEnvironment as Env;

#[AllowMockObjectsWithoutExpectations]
class CommandMultipleChoiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Env::reset();
        Env::$appInstance = $this->createStub(Application::class);
    }

    protected function tearDown(): void
    {
        Env::cleanup();

        parent::tearDown();
    }

    /**
     * @return array<string, array{0: mixed, 1: string|null, 2: array}>
     */
    public static function answers(): array
    {
        return [
            'an answer' => [null, "0,2\n", ['api', 'web']],
            'an answer in place of the default' => [[0, 2], "1\n", ['admin']],
            'an empty answer with a list as default' => [[0, 2], "\n", ['api', 'web']],
            'an empty answer with a text as default' => ['0,2', "\n", ['api', 'web']],
            'an empty answer with the first option as default' => [0, "\n", ['api']],
            'an empty answer with a value as default' => ['web', "\n", ['web']],
            'nobody to ask with a default' => [[1, 2], null, ['admin', 'web']],
            'nobody to ask without a default' => [null, null, []],
            'nobody to ask with an empty list as default' => [[], null, []],
        ];
    }

    #[DataProvider('answers')]
    public function testMultipleChoiceReturnsTheSelectedOptions(mixed $default, ?string $answer, array $expected): void
    {
        $command = new class extends Command
        {
            protected $name = 'test:choose';

            public function choose(ArrayInput $input, mixed $default): array
            {
                $this->input = $input;
                $this->output = new BufferedOutput();

                return $this->multipleChoice('Which modules?', ['api', 'admin', 'web'], $default);
            }
        };
        $command->setHelperSet(new HelperSet(['question' => new QuestionHelper()]));

        $input = new ArrayInput([]);
        $input->setInteractive($answer !== null);

        if ($answer !== null) {
            $stream = fopen('php://memory', 'r+');
            fwrite($stream, $answer);
            rewind($stream);
            $input->setStream($stream);
        }

        $this->assertSame($expected, $command->choose($input, $default));
    }
}
