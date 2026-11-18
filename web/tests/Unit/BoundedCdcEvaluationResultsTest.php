<?php

namespace Tests\Unit;

use App\Services\BoundedCdcEvaluationResults;
use Tests\TestCase;

class BoundedCdcEvaluationResultsTest extends TestCase
{
    private string $sourceDirectory;

    private string $temporaryDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sourceDirectory = config('cdc_assessment.bounded_results_directory');
        $this->assertDirectoryExists($this->sourceDirectory);

        $this->temporaryDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'carepulse-bounded-'.bin2hex(random_bytes(8));
        $this->assertTrue(mkdir($this->temporaryDirectory, 0700));
    }

    protected function tearDown(): void
    {
        if (isset($this->temporaryDirectory) && is_dir($this->temporaryDirectory)) {
            foreach (glob($this->temporaryDirectory.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($this->temporaryDirectory);
        }

        parent::tearDown();
    }

    public function test_genuine_versioned_artifacts_validate_with_lf_and_crlf_line_endings(): void
    {
        foreach (["\n", "\r\n"] as $lineEnding) {
            $this->copyArtifactsWithLineEnding($lineEnding);
            config(['cdc_assessment.bounded_results_directory' => $this->temporaryDirectory]);

            $results = app(BoundedCdcEvaluationResults::class)->results();

            $this->assertNotNull($results);
            $this->assertSame('brfss2015-rf-bounded-v1.0.0', $results['evaluation']['version']);
            $this->assertSame(19996, $results['freeze']['validation_rows']);
            $this->assertSame(21655, $results['evaluation']['test_rows']);
        }
    }

    public function test_recorded_hash_matches_lf_normalised_genuine_threshold_freeze(): void
    {
        $evaluation = json_decode(
            file_get_contents($this->sourceDirectory.'/final_evaluation.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $freezeContents = file_get_contents($this->sourceDirectory.'/threshold_freeze.json');
        $normalisedContents = $this->normaliseLineEndings($freezeContents);

        $this->assertSame(
            $evaluation['threshold_freeze_sha256'],
            hash('sha256', $normalisedContents),
        );
    }

    public function test_changing_a_threshold_value_fails_integrity_verification(): void
    {
        $this->copyArtifactsWithLineEnding("\n");
        config(['cdc_assessment.bounded_results_directory' => $this->temporaryDirectory]);

        $evaluationPath = $this->temporaryDirectory.'/final_evaluation.json';
        $evaluation = json_decode(file_get_contents($evaluationPath), true, flags: JSON_THROW_ON_ERROR);
        $freezePath = $this->temporaryDirectory.'/threshold_freeze.json';
        $freeze = json_decode(file_get_contents($freezePath), true, flags: JSON_THROW_ON_ERROR);
        $freeze['selected']['threshold'] += 0.001;
        $mutatedContents = json_encode($freeze, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
        file_put_contents($freezePath, $mutatedContents);

        $this->assertNotSame(
            $evaluation['threshold_freeze_sha256'],
            hash('sha256', $this->normaliseLineEndings($mutatedContents)),
        );
        $this->assertNull(app(BoundedCdcEvaluationResults::class)->results());
    }

    private function copyArtifactsWithLineEnding(string $lineEnding): void
    {
        foreach (['final_evaluation.json', 'threshold_freeze.json', 'prototype_artifact.json'] as $filename) {
            $contents = file_get_contents($this->sourceDirectory.'/'.$filename);
            $contents = $this->normaliseLineEndings($contents);
            if ($lineEnding === "\r\n") {
                $contents = str_replace("\n", "\r\n", $contents);
            }

            file_put_contents($this->temporaryDirectory.'/'.$filename, $contents);
        }
    }

    private function normaliseLineEndings(string $contents): string
    {
        return str_replace(["\r\n", "\r"], "\n", $contents);
    }
}
