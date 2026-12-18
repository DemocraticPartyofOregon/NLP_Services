<?php

declare(strict_types=1);

namespace Drupal\Tests\nlpservices\Unit\Config;

use Drupal;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Form\FormState;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\nlpservices\Config\PartyOrganizationForm;
use Drupal\nlpservices\NlpConfiguration;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;

#[CoversClass(PartyOrganizationForm::class)]
#[Group('nlpservices')]
class PartyOrganizationFormTest extends UnitTestCase {

  private NlpConfiguration&MockObject $nlpConfigurationMock;
  private MessengerInterface&MockObject $messengerMock;

  protected function setUp(): void {
    parent::setUp();
    $this->nlpConfigurationMock = $this->createMock(NlpConfiguration::class);
    $this->messengerMock = $this->createMock(MessengerInterface::class);

    $container = new ContainerBuilder();
    $container->set('string_translation', $this->getStringTranslationStub());
    $container->set('messenger', $this->messengerMock);
    Drupal::setContainer($container);
  }

  protected function tearDown(): void {
    parent::tearDown();
    Drupal::setContainer(new ContainerBuilder());
  }

  private function buildForm(): PartyOrganizationForm {
    $form = new PartyOrganizationForm($this->nlpConfigurationMock);
    $form->setStringTranslation($this->getStringTranslationStub());
    $form->setMessenger($this->messengerMock);
    return $form;
  }

  public function testCreateUsesTheConfigurationService(): void {
    $container = new ContainerBuilder();
    $container->set('nlpservices.configuration', $this->nlpConfigurationMock);
    $this->assertInstanceOf(PartyOrganizationForm::class, PartyOrganizationForm::create($container));
  }

  public function testGetFormId(): void {
    $this->assertSame('nlpservices_party_organization_form', $this->buildForm()->getFormId());
  }

  public function testBuildFormShowsTheSavedOrganization(): void {
    $this->nlpConfigurationMock->method('getPartyOrganization')->willReturn(NlpConfiguration::ORGANIZED_BY_LD);
    $form = $this->buildForm()->buildForm([], new FormState());

    $this->assertSame('radios', $form['party_organization']['#type']);
    $this->assertSame('ld', $form['party_organization']['#default_value']);
    $this->assertSame(['county', 'ld'], array_keys($form['party_organization']['#options']));
  }

  public function testSubmitFormSavesAnHdOrganization(): void {
    $this->nlpConfigurationMock->expects($this->once())->method('setPartyOrganization')->with('ld');
    $this->messengerMock->expects($this->once())->method('addStatus');

    $formState = new FormState();
    $formState->setValue('party_organization', 'ld');
    $form = [];
    $this->buildForm()->submitForm($form, $formState);
  }

  public function testSubmitFormSavesAnUnknownValueAsCounty(): void {
    $this->nlpConfigurationMock->expects($this->once())->method('setPartyOrganization')->with('county');

    $formState = new FormState();
    $formState->setValue('party_organization', 'precinct');
    $form = [];
    $this->buildForm()->submitForm($form, $formState);
  }

}
