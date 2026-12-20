<?php

declare(strict_types=1);

namespace Drupal\kin_bank_import\Civicrm;

/**
 * Runs the CiviCRM jobs that follow a bank CSV import, in order.
 *
 * 1. Job.recurringgenerate (ca.civicrm.contributionrecur): the "Offline
 *    Payments Recurring Contributions Generation" job.
 * 2. KinpaymentsPayment.match_payments (kinpayments) with
 *    include_unmatched=1: the "Match Payments" job.
 *
 * If a job fails, the jobs after it are not run, so payments are never
 * matched against a half-generated set of contributions.
 *
 * Plain PHP with no Drupal or CiviCRM dependencies: the APIv3 call is passed
 * in, so the sequencing and messages can be unit tested without CiviCRM.
 */
final class PaymentJobRunner {

  public const JOBS = [
    [
      'label' => 'Recurring Offline Payments',
      'entity' => 'Job',
      'action' => 'recurringgenerate',
      'params' => [],
    ],
    [
      'label' => 'Match Payments',
      'entity' => 'KinpaymentsPayment',
      'action' => 'match_payments',
      'params' => ['include_unmatched' => 1],
    ],
  ];

  /**
   * @var callable(string, string, array): array
   */
  private $api3;

  /**
   * @param callable(string, string, array): array $api3
   *   Makes an APIv3 call, e.g. civicrm_api3(...) once CiviCRM is initialised.
   *   It may throw or return an array with is_error set.
   */
  public function __construct(callable $api3) {
    $this->api3 = $api3;
  }

  /**
   * Runs every job in order, stopping at the first failure.
   *
   * @return list<JobOutcome>
   *   One outcome per job, including the jobs skipped after a failure.
   */
  public function run(): array {
    $outcomes = [];
    $failed = NULL;

    foreach (self::JOBS as $job) {
      if ($failed !== NULL) {
        $outcomes[] = new JobOutcome($job['label'], JobOutcome::SKIPPED, sprintf('Not run because %s failed.', $failed));
        continue;
      }

      try {
        $result = ($this->api3)($job['entity'], $job['action'], $job['params']);
        if (!empty($result['is_error'])) {
          throw new \RuntimeException((string) ($result['error_message'] ?? 'Unknown error.'));
        }
      }
      catch (\Throwable $e) {
        $failed = $job['label'];
        $outcomes[] = new JobOutcome($job['label'], JobOutcome::FAILED, $e->getMessage());
        continue;
      }

      $outcomes[] = new JobOutcome($job['label'], JobOutcome::SUCCEEDED, self::summarise($result['values'] ?? NULL));
    }

    return $outcomes;
  }

  /**
   * Turns an APIv3 result's "values" into one line of plain text.
   *
   * - recurringgenerate returns an HTML string: "3 contribution record(s) were
   *   processed.<br />…one line per contribution…". Only the first line is
   *   kept.
   * - match_payments returns counts, e.g. ['matched' => 3, 'unmatched' => 1],
   *   shown as "3 matched, 1 unmatched".
   */
  public static function summarise(mixed $values): string {
    if (is_string($values)) {
      $first = preg_split('#<br\s*/?>#i', $values)[0];
      return trim(html_entity_decode(strip_tags($first), ENT_QUOTES | ENT_HTML5));
    }
    if (is_array($values)) {
      // A single row wrapped in a list.
      if (array_is_list($values) && count($values) === 1 && is_array($values[0])) {
        $values = $values[0];
      }
      $parts = [];
      foreach ($values as $key => $value) {
        if (is_scalar($value) && !is_int($key)) {
          $parts[] = $value . ' ' . $key;
        }
        elseif (is_string($value)) {
          $parts[] = self::summarise($value);
        }
      }
      return implode(', ', array_filter($parts, 'strlen'));
    }
    return '';
  }

}
