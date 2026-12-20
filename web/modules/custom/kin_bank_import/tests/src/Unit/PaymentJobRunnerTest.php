<?php

declare(strict_types=1);

namespace Drupal\Tests\kin_bank_import\Unit;

use Drupal\kin_bank_import\Civicrm\JobOutcome;
use Drupal\kin_bank_import\Civicrm\PaymentJobRunner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Tests the order, parameters and messages of the post-import CiviCRM jobs.
 */
#[CoversClass(PaymentJobRunner::class)]
#[Group('kin_bank_import')]
final class PaymentJobRunnerTest extends TestCase {

  /**
   * @var list<array{0: string, 1: string, 2: array}>
   */
  private array $calls = [];

  /**
   * Builds a fake civicrm_api3() that records calls and returns canned results.
   *
   * @param array<string, array|\Throwable> $results
   *   Keyed by "Entity.action".
   */
  private function api(array $results): callable {
    return function (string $entity, string $action, array $params) use ($results): array {
      $this->calls[] = [$entity, $action, $params];
      $result = $results["$entity.$action"] ?? ['is_error' => 0, 'values' => []];
      if ($result instanceof \Throwable) {
        throw $result;
      }
      return $result;
    };
  }

  public function testRunsOfflinePaymentsThenMatchPaymentsWithIncludeUnmatched(): void {
    (new PaymentJobRunner($this->api([])))->run();

    $this->assertSame([
      ['Job', 'recurringgenerate', []],
      ['KinpaymentsPayment', 'match_payments', ['include_unmatched' => 1]],
    ], $this->calls);
  }

  public function testSuccessMessagesSummariseEachJob(): void {
    $outcomes = (new PaymentJobRunner($this->api([
      'Job.recurringgenerate' => [
        'is_error' => 0,
        'values' => '2 contribution record(s) were processed.<br />Contact 12: £5.00<br />Contact 34: £10.00',
      ],
      'KinpaymentsPayment.match_payments' => [
        'is_error' => 0,
        'values' => ['matched' => 3, 'unmatched' => 1, 'pending' => 0, 'matched pending' => 2, 'errors' => 0],
      ],
    ])))->run();

    $this->assertSame([JobOutcome::SUCCEEDED, JobOutcome::SUCCEEDED], array_column($outcomes, 'status'));
    $this->assertSame('Recurring Offline Payments', $outcomes[0]->label);
    $this->assertSame('2 contribution record(s) were processed.', $outcomes[0]->message);
    $this->assertSame('Match Payments', $outcomes[1]->label);
    $this->assertSame('3 matched, 1 unmatched, 0 pending, 2 matched pending, 0 errors', $outcomes[1]->message);
  }

  public function testNoContributionsMessage(): void {
    $outcomes = (new PaymentJobRunner($this->api([
      'Job.recurringgenerate' => ['is_error' => 0, 'values' => 'No contribution records were processed.'],
    ])))->run();
    $this->assertSame('No contribution records were processed.', $outcomes[0]->message);
  }

  public function testMatchPaymentsIsSkippedWhenOfflinePaymentsThrows(): void {
    $outcomes = (new PaymentJobRunner($this->api([
      'Job.recurringgenerate' => new \RuntimeException('API (Job, recurringgenerate) does not exist'),
    ])))->run();

    $this->assertCount(1, $this->calls, 'Match Payments must not be called.');
    $this->assertSame(JobOutcome::FAILED, $outcomes[0]->status);
    $this->assertSame('API (Job, recurringgenerate) does not exist', $outcomes[0]->message);
    $this->assertSame(JobOutcome::SKIPPED, $outcomes[1]->status);
    $this->assertSame('Not run because Recurring Offline Payments failed.', $outcomes[1]->message);
  }

  public function testIsErrorResultCountsAsFailure(): void {
    $outcomes = (new PaymentJobRunner($this->api([
      'Job.recurringgenerate' => ['is_error' => 1, 'error_message' => 'Lock not acquired'],
    ])))->run();

    $this->assertCount(1, $this->calls);
    $this->assertSame([JobOutcome::FAILED, JobOutcome::SKIPPED], array_column($outcomes, 'status'));
    $this->assertSame('Lock not acquired', $outcomes[0]->message);
  }

  public function testMatchPaymentsFailureIsReported(): void {
    $outcomes = (new PaymentJobRunner($this->api([
      'KinpaymentsPayment.match_payments' => new \Exception('DB error'),
    ])))->run();

    $this->assertSame([JobOutcome::SUCCEEDED, JobOutcome::FAILED], array_column($outcomes, 'status'));
    $this->assertSame('DB error', $outcomes[1]->message);
  }

  public function testSummariseUnwrapsSingleRowAndHandlesEmptyValues(): void {
    $this->assertSame('1 matched, 0 errors', PaymentJobRunner::summarise([['matched' => 1, 'errors' => 0]]));
    $this->assertSame('', PaymentJobRunner::summarise(NULL));
    $this->assertSame('', PaymentJobRunner::summarise([]));
    $this->assertSame('Tom & Jerry', PaymentJobRunner::summarise('<b>Tom &amp; Jerry</b><br/>x'));
  }

}
