<?php

declare(strict_types=1);

namespace Tests\Feature\Rag;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * The DTOs in App\Rag\Contract are generated, never hand-written. If the
 * vendored contract changes and nobody regenerates, the portal would keep
 * parsing a shape the RAG API no longer sends — so the drift check runs with
 * the test suite, not only in CI.
 */
final class ContractIsUpToDateTest extends TestCase
{
    public function test_the_generated_dtos_match_the_vendored_contract(): void
    {
        $process = new Process(
            ['php', 'scripts/generate-contract-dtos.php', '--check'],
            dirname(__DIR__, 3),
        );

        $process->run();

        $this->assertSame(
            0,
            $process->getExitCode(),
            "Generated contract DTOs are out of date.\n"
            ."Run: php scripts/generate-contract-dtos.php\n\n"
            .$process->getErrorOutput(),
        );
    }
}
