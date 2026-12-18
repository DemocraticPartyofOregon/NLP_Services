<?php

declare(strict_types=1);

namespace Drupal\Tests\nlpservices\Unit\Form;

use Drupal;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Form\FormState;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\nlpservices\Form\ChangeCommitteeForm;
use Drupal\nlpservices\NlpConfiguration;
use Drupal\nlpservices\NlpSessionData;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\Group;

#[CoversClass(\Drupal\nlpservices\Form\ChangeCommitteeForm::class)]
#[CoversMethod(\Drupal\nlpservices\Form\ChangeCommitteeForm::class, 'getFormId')]
#[CoversMethod(\Drupal\nlpservices\Form\ChangeCommitteeForm::class, 'buildForm')]
#[CoversMethod(\Drupal\nlpservices\Form\ChangeCommitteeForm::class, 'submitForm')]
#[Group('nlpservices')]
class ChangeCommitteeFormTest extends UnitTestCase {

  private NlpSessionData $sessionDataMock;
  private NlpConfiguration $nlpConfigurationMock;
  private MessengerInterface $messengerMock;

  protected function setUp(): void {
    parent::setUp();

    $this->sessionDataMock      = $this->createMock(NlpSessionData::class);
    $this->nlpConfigurationMock = $this->createMock(NlpConfiguration::class);
    $this->messengerMock        = $this->createMock(MessengerInterface::class);

    $container = new ContainerBuilder();
    $container->set('messenger', $this->messengerMock);
    $container->set('string_translation', $this->getStringTranslationStub());
    Drupal::setContainer($container);
  }

  protected function tearDown(): void {
    parent::tearDown();
    Drupal::setContainer(new ContainerBuilder());
  }

  // -------------------------------------------------------------------------
  // Helpers
  // -------------------------------------------------------------------------

  private function buildFormInstance(): ChangeCommitteeForm {
    $form = new ChangeCommitteeForm(
      $this->sessionDataMock,
      $this->nlpConfigurationMock,
    );
    $form->setStringTranslation($this->getStringTranslationStub());
    $form->setMessenger($this->messengerMock);
    return $form;
  }

  // -------------------------------------------------------------------------
  // getFormId
  // -------------------------------------------------------------------------

  public function testGetFormIdReturnsExpectedString(): void {
    $this->assertSame('change_committee_form', $this->buildFormInstance()->getFormId());
  }

  // -------------------------------------------------------------------------
  // buildForm
  // -------------------------------------------------------------------------

  public function testBuildFormOptionsAreKeyedByCommitteeName(): void {
    $this->sessionDataMock->method('getCommittee')->willReturn('Hinds');
    $this->nlpConfigurationMock->method('getCommitteeNames')->willReturn(['Hinds', 'Madison']);

    $form = $this->buildFormInstance()->buildForm([], new FormState());

    $this->assertSame(['Hinds' => 'Hinds', 'Madison' => 'Madison'], $form['committee_select']['#options']);
    $this->assertTrue($form['committee_select']['#required']);
    $this->assertArrayHasKey('submit', $form);
  }

  public function testBuildFormDefaultsToCurrentCommittee(): void {
    $this->sessionDataMock->method('getCommittee')->willReturn('Madison');
    $this->nlpConfigurationMock->method('getCommitteeNames')->willReturn(['Hinds', 'Madison']);

    $form = $this->buildFormInstance()->buildForm([], new FormState());

    $this->assertSame('Madison', $form['committee_select']['#default_value']);
    $this->assertStringContainsString('Currently managing Madison', (string) $form['current_committee']['#markup']);
  }

  public function testBuildFormUnknownCommitteeHasNoDefault(): void {
    $this->sessionDataMock->method('getCommittee')->willReturn('');
    $this->nlpConfigurationMock->method('getCommitteeNames')->willReturn(['Hinds', 'Madison']);

    $form = $this->buildFormInstance()->buildForm([], new FormState());

    $this->assertSame('', $form['committee_select']['#default_value']);
    $this->assertStringContainsString('No committee is selected', (string) $form['current_committee']['#markup']);
  }

  public function testBuildFormHandlesNoConfiguredCounties(): void {
    $this->sessionDataMock->method('getCommittee')->willReturn('');
    $this->nlpConfigurationMock->method('getCommitteeNames')->willReturn([]);

    $form = $this->buildFormInstance()->buildForm([], new FormState());

    $this->assertSame([], $form['committee_select']['#options']);
  }

  // -------------------------------------------------------------------------
  // submitForm
  // -------------------------------------------------------------------------

  public function testSubmitFormStoresCommitteeAndResetsTurfContext(): void {
    $stored = [];
    $this->sessionDataMock->method('set')
      ->willReturnCallback(function ($key, $value) use (&$stored) { $stored[$key] = $value; });
    $this->messengerMock->expects($this->once())->method('addStatus');

    $formState = new FormState();
    $formState->setValue('committee_select', 'Madison');
    $form = [];
    $this->buildFormInstance()->submitForm($form, $formState);

    $this->assertSame(
      ['Committee' => 'Madison', 'currentFolderId' => 0, 'currentHd' => 0, 'currentPct' => ''],
      $stored
    );
  }

  public function testSubmitFormRedirectsToManageCommittee(): void {
    $formState = new FormState();
    $formState->setValue('committee_select', 'Madison');
    $form = [];
    $this->buildFormInstance()->submitForm($form, $formState);

    $this->assertSame('nlpservices.manage_committee_menu', $formState->getRedirect()->getRouteName());
  }

}
