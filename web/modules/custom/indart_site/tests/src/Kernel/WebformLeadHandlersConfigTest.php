<?php

declare(strict_types=1);

namespace Drupal\Tests\indart_site\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\webform\Entity\Webform;

/**
 * Verifies config-driven lead handlers and manager email token resolution.
 */
final class WebformLeadHandlersConfigTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'user',
    'token',
    'webform',
    'indart_site',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installSchema('system', ['sequences']);
    $this->installEntitySchema('user');
    $this->installEntitySchema('webform_submission');
    $this->installSchema('webform', ['webform']);
    $this->installConfig(['webform', 'indart_site']);
  }

  public function testManagerNotificationUsesSettingsToken(): void {
    $webform = Webform::create([
      'id' => 'lead_config_test',
      'title' => 'Lead config test',
      'status' => Webform::STATUS_OPEN,
    ]);
    $webform->setElements([
      'name' => ['#type' => 'textfield', '#title' => 'Name', '#required' => TRUE],
      'phone' => ['#type' => 'textfield', '#title' => 'Phone', '#required' => TRUE],
      'actions' => ['#type' => 'webform_actions'],
    ]);
    $webform->set('handlers', [
      'manager_notification' => [
        'id' => 'email',
        'handler_id' => 'manager_notification',
        'label' => 'Manager notification',
        'status' => TRUE,
        'weight' => 10,
        'settings' => [
          'states' => ['completed'],
          'to_mail' => '[indart:manager_emails]',
          'subject' => 'Test subject',
          'body' => 'Test body',
          'from_mail' => '_default',
          'from_name' => '_default',
          'to_options' => [],
          'bcc_mail' => '',
          'bcc_options' => [],
          'cc_mail' => '',
          'cc_options' => [],
          'reply_to' => '',
          'return_path' => '',
          'sender_mail' => '',
          'sender_name' => '',
          'excluded_elements' => [],
          'ignore_access' => FALSE,
          'exclude_empty' => TRUE,
          'exclude_empty_checkbox' => FALSE,
          'exclude_attachments' => FALSE,
          'html' => FALSE,
          'attachments' => FALSE,
          'twig' => FALSE,
          'theme_name' => '',
          'langcode' => '',
          'parameters' => [],
          'debug' => FALSE,
        ],
      ],
    ]);
    $webform->save();

    $this->config('indart_site.settings')
      ->set('manager_emails', ['first@example.test', 'second@example.test'])
      ->save();

    $storedToMail = \Drupal::config('webform.webform.lead_config_test')->get('handlers.manager_notification.settings.to_mail');
    $this->assertSame('[indart:manager_emails]', $storedToMail);

    $token = $this->container->get('token');
    $resolved = $token->replace('[indart:manager_emails]', [], ['clear' => TRUE]);
    $this->assertSame('first@example.test,second@example.test', $resolved);

    $this->config('indart_site.settings')
      ->set('manager_emails', ['new@example.test'])
      ->save();
    $resolvedUpdated = $token->replace('[indart:manager_emails]', [], ['clear' => TRUE]);
    $this->assertSame('new@example.test', $resolvedUpdated);
  }

}

