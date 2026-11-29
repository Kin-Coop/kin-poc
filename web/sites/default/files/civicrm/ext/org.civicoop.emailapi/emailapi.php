<?php
require_once 'emailapi.civix.php';
use CRM_Emailapi_ExtensionUtil as E;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Implements hook_civicrm_container().
 */
function emailapi_civicrm_container(ContainerBuilder $container) {
  if (class_exists('Civi\Emailapi\CompilerPass')) {
    $container->addCompilerPass(new Civi\Emailapi\CompilerPass());
  }
}

/**
 * Implements hook_civicrm_config().
 */
function emailapi_civicrm_config(&$config) {
  _emailapi_civix_civicrm_config($config);
}

/**
 * Implements hook_civicrm_install().
 */
function emailapi_civicrm_install() {
  _emailapi_civix_civicrm_install();
}

/**
 * Implements hook_civicrm_enable().
 */
function emailapi_civicrm_enable() {
  _emailapi_civix_civicrm_enable();
}

/**
 * Implements hook_civicrm_scanClasses().
 */
function emailapi_civicrm_scanClasses(array &$classes) {
  // Example 1: Declare the exact classes that should be scanned.
  // $classes[] = "CRM_Example_Class";

  // Example 2: Scan specific subfolder(s)
  \Civi\Core\ClassScanner::scanFolders($classes, __DIR__, 'Civi/Api4', '\\');
  // \Civi\Core\ClassScanner::scanFolders($classes, __DIR__, 'Civi/Foobar', '\\');
  // \Civi\Core\ClassScanner::scanFolders($classes, __DIR__, 'CRM/Foobar', '_');

  // Example 3: Scan specific folder(s), with exclusions
  // \Civi\Core\ClassScanner::scanFolders($classes, __DIR__, 'Civi', '\\', ';...regex...;');
}
