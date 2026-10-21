<?php
declare(strict_types=1);

namespace Pringuin\OpenDxpHealthBundle\Tests\Check;

use DateInterval;
use DateTimeImmutable;
use Pringuin\OpenDxpHealthBundle\Check\PhpVersionCheck;
use Pringuin\OpenDxpHealthBundle\Report\HealthStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The check reads the running PHP version from the PHP_*_VERSION constants, so
 * the tests steer it by overriding the EOL date and minimum secure version of
 * exactly that minor version.
 */
#[CoversClass(PhpVersionCheck::class)]
final class PhpVersionCheckTest extends TestCase
{
    public function testReportsOkWhileTheEndOfLifeIsFarAway(): void
    {
        $check = $this->checkWithEolInDays(400);

        $result = $check->run();

        self::assertSame(HealthStatus::OK, $result->status);
        self::assertStringContainsString('is supported until', $result->summary);
    }

    public function testWarnsWhenTheEndOfLifeIsWithinTheWarningPeriod(): void
    {
        $check = $this->checkWithEolInDays(30);

        $result = $check->run();

        self::assertSame(HealthStatus::WARNING, $result->status);
        self::assertStringContainsString('reaches end of life on', $result->summary);
        self::assertStringContainsString('in 30 day(s)', $result->summary);
    }

    public function testWarnsOnTheLastDayOfTheWarningPeriod(): void
    {
        $check = $this->checkWithEolInDays(90);

        self::assertSame(HealthStatus::WARNING, $check->run()->status);
    }

    public function testReportsCriticalAfterTheEndOfLife(): void
    {
        $check = $this->checkWithEolInDays(-10);

        $result = $check->run();

        self::assertSame(HealthStatus::CRITICAL, $result->status);
        self::assertStringContainsString('reached end of life', $result->summary);
        self::assertStringContainsString('10 day(s) ago', $result->summary);
    }

    public function testWarnsOnTheEndOfLifeDateItself(): void
    {
        $check = $this->checkWithEolInDays(0);

        self::assertSame(HealthStatus::WARNING, $check->run()->status);
    }

    public function testWarnsAboutAnUnparsableEndOfLifeDate(): void
    {
        $check = new PhpVersionCheck([$this->runningMinorVersion() => 'not-a-date']);

        $result = $check->run();

        self::assertSame(HealthStatus::WARNING, $result->status);
        self::assertStringContainsString('is not a valid Y-m-d date', $result->summary);
    }

    public function testReportsCriticalWhenTheRunningReleaseIsOlderThanTheMinimumSecureVersion(): void
    {
        $check = new PhpVersionCheck(
            [$this->runningMinorVersion() => $this->dateInDays(400)],
            minimumSecureVersions: [$this->runningMinorVersion() => $this->runningMinorVersion() . '.9999'],
        );

        $result = $check->run();

        self::assertSame(HealthStatus::CRITICAL, $result->status);
        self::assertStringContainsString('has known security vulnerabilities', $result->summary);
        self::assertStringContainsString($this->runningMinorVersion() . '.9999 or later', $result->summary);
    }

    public function testReportsOkWhenTheRunningReleaseMatchesTheMinimumSecureVersion(): void
    {
        $check = new PhpVersionCheck(
            [$this->runningMinorVersion() => $this->dateInDays(400)],
            minimumSecureVersions: [$this->runningMinorVersion() => $this->runningRelease()],
        );

        self::assertSame(HealthStatus::OK, $check->run()->status);
    }

    public function testReportsTheEndOfLifeBeforeAnOutdatedRelease(): void
    {
        $check = new PhpVersionCheck(
            [$this->runningMinorVersion() => $this->dateInDays(-10)],
            minimumSecureVersions: [$this->runningMinorVersion() => $this->runningMinorVersion() . '.9999'],
        );

        self::assertStringContainsString('reached end of life', $check->run()->summary);
    }

    public function testWarnsAboutAnUnparsableMinimumSecureVersion(): void
    {
        $check = new PhpVersionCheck(
            [$this->runningMinorVersion() => $this->dateInDays(400)],
            minimumSecureVersions: [$this->runningMinorVersion() => 'latest'],
        );

        $result = $check->run();

        self::assertSame(HealthStatus::WARNING, $result->status);
        self::assertStringContainsString('is not a valid x.y.z version', $result->summary);
    }

    public function testTheBuiltInEolTableCoversTheRunningVersion(): void
    {
        $result = (new PhpVersionCheck())->run();

        self::assertStringNotContainsString('No EOL date is known', $result->summary);
    }

    private function runningMinorVersion(): string
    {
        return sprintf('%d.%d', PHP_MAJOR_VERSION, PHP_MINOR_VERSION);
    }

    /** Pins the minimum secure version to the running release so only the EOL date decides the status. */
    private function checkWithEolInDays(int $days): PhpVersionCheck
    {
        return new PhpVersionCheck(
            [$this->runningMinorVersion() => $this->dateInDays($days)],
            minimumSecureVersions: [$this->runningMinorVersion() => $this->runningRelease()],
        );
    }

    private function runningRelease(): string
    {
        return sprintf('%d.%d.%d', PHP_MAJOR_VERSION, PHP_MINOR_VERSION, PHP_RELEASE_VERSION);
    }

    private function dateInDays(int $days): string
    {
        $today = new DateTimeImmutable('today');
        $interval = new DateInterval(sprintf('P%dD', abs($days)));

        return ($days < 0 ? $today->sub($interval) : $today->add($interval))->format('Y-m-d');
    }
}
