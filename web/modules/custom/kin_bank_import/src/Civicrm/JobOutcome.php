<?php

declare(strict_types=1);

namespace Drupal\kin_bank_import\Civicrm;

/**
 * What happened when PaymentJobRunner ran (or skipped) one CiviCRM job.
 */
final class JobOutcome {

  public const SUCCEEDED = 'succeeded';
  public const FAILED = 'failed';
  public const SKIPPED = 'skipped';

  public function __construct(
    public readonly string $label,
    public readonly string $status,
    public readonly string $message,
  ) {}

}
