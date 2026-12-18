<?php

declare(strict_types=1);

namespace Drupal\Tests\nlpservices\Unit\Form;

use Drupal;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\TempStore\PrivateTempStoreFactory;
use Drupal\nlpservices\DrupalUser;
use Drupal\nlpservices\Form\DeleteDrupalAccountsForm;
use Drupal\nlpservices\NlpNls;
use Drupal\nlpservices\NlpSearchBar;
use Drupal\nlpservices\NlpSessionData;
use Drupal\nlpservices\NlpUserDisplay;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\Group;

#[CoversClass(\Drupal\nlpservices\Form\DeleteDrupalAccountsForm::class)]
#[CoversMethod(\Drupal\nlpservices\Form\DeleteDrupalAccountsForm::class, 'getFormId')]
#[CoversMethod(\Drupal\nlpservices\Form\DeleteDrupalAccountsForm::class, 'buildForm')]
#[CoversMethod(\Drupal\nlpservices\Form\DeleteDrupalAccountsForm::class, 'validateForm')]
#[CoversMethod(\Drupal\nlpservices\Form\DeleteDrupalAccountsForm::class, 'submitForm')]
#[CoversMethod(\Drupal\nlpservices\Form\DeleteDrupalAccountsForm::class, 'hdsWithUsers')]
#[CoversMethod(\Drupal\nlpservices\Form\DeleteDrupalAccountsForm::class, 'justUsersInHd')]
#[Group('nlpservices')]
class DeleteDrupalAccountsFormTest extends UnitTestCase {

  private DrupalUser $drupalUserMock;
  private NlpUserDisplay $userDisplayMock;
  private NlpSearchBar $searchBarMock;
  private PrivateTempStoreFactory $privateTempstoreMock;
  private NlpSessionData $sessionDataMock;
  private NlpNls $nlsMock;
  private MessengerInterface $messengerMock;

  protected function setUp(): void {
    parent::setUp();

    $this->drupalUserMock       = $this->createMock(DrupalUser::class);
    $this->userDisplayMock      = $this->createMock(NlpUserDisplay::class);
    $this->searchBarMock        = $this->createMock(NlpSearchBar::class);
    $this->privateTempstoreMock = $this->createMock(PrivateTempStoreFactory::class);
    $this->sessionDataMock      = $this->createMock(NlpSessionData::class);
    // A site organized by county (Oregon) has no county filter.
    $this->sessionDataMock->method('setNewCounties')->willReturn([[], 0]);
    $this->sessionDataMock->method('limitHdOptions')->willReturnArgument(0);
    $this->nlsMock              = $this->createMock(NlpNls::class);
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

  private function buildFormInstance(): DeleteDrupalAccountsForm {
    $form = new DeleteDrupalAccountsForm(
      $this->drupalUserMock,
      $this->userDisplayMock,
      $this->searchBarMock,
      $this->privateTempstoreMock,
      $this->sessionDataMock,
      $this->nlsMock,
    );
    $form->setStringTranslation($this->getStringTranslationStub());
    $form->setMessenger($this->messengerMock);
    return $form;
  }

  private function baseUser(int $uid, int|string $hd = '1'): array {
    return [
      'uid'       => $uid,
      'firstName' => 'Test',
      'lastName'  => 'User',
      'hd'        => $hd,
      'roles'     => [],
    ];
  }

  /**
   * Configure mocks for a successful first-render buildForm.
   */
  private function configureBuildFormMocks(string $county = 'TestCounty'): void {
    $this->sessionDataMock->method('getCommittee')->willReturn($county);
    $this->drupalUserMock->method('isNlpAdminUser')->willReturn(TRUE);
    $this->drupalUserMock->method('getUsers')->willReturn([]);
    $this->sessionDataMock->method('getSavedHd')->willReturn('');
    $this->sessionDataMock->method('getSavedHdIndex')->willReturn(0);
    $this->searchBarMock->method('searchBar')->willReturn([]);
    $this->userDisplayMock->method('displayUsers')->willReturn([]);
  }

  /**
   * Configure mocks for buildForm when reenter is already set.
   */
  private function configureBuildFormReenterMocks(string $county = 'TestCounty'): void {
    $this->drupalUserMock->method('getUsers')->willReturn([]);
    $this->sessionDataMock->method('getCommittee')->willReturn($county);
    $this->sessionDataMock->method('getSavedHd')->willReturn('');
    $this->sessionDataMock->method('getSavedHdIndex')->willReturn(0);
    $this->searchBarMock->method('searchBar')->willReturn([]);
    $this->userDisplayMock->method('displayUsers')->willReturn([]);
  }

  // -------------------------------------------------------------------------
  // getFormId
  // -------------------------------------------------------------------------

  public function testGetFormIdReturnsExpectedString(): void {
    $this->assertSame('nlpservices_delete_drupal_user_form', $this->buildFormInstance()->getFormId());
  }

  // -------------------------------------------------------------------------
  // buildForm
  // -------------------------------------------------------------------------

  public function testBuildFormSetsReenterAndCountyOnFirstRender(): void {
    $this->configureBuildFormMocks();

    $formState = new FormState();
    $this->buildFormInstance()->buildForm([], $formState);

    $this->assertTrue($formState->get('reenter'));
    $this->assertSame('TestCounty', $formState->get('committee'));
  }

  public function testBuildFormSetsPageToDisplayUsersOnFirstRender(): void {
    $this->configureBuildFormMocks();

    $formState = new FormState();
    $this->buildFormInstance()->buildForm([], $formState);

    $this->assertSame('displayUsers', $formState->get('page'));
  }

  public function testBuildFormSetsCountySelectedWhenNotAdminUser(): void {
    $this->sessionDataMock->method('getCommittee')->willReturn('TestCounty');
    $this->drupalUserMock->method('isNlpAdminUser')->willReturn(FALSE);
    $this->drupalUserMock->method('getUsers')->willReturn([]);
    $this->sessionDataMock->method('getSavedHd')->willReturn('');
    $this->sessionDataMock->method('getSavedHdIndex')->willReturn(0);
    $this->searchBarMock->method('searchBar')->willReturn([]);
    $this->userDisplayMock->method('displayUsers')->willReturn([]);

    $formState = new FormState();
    $this->buildFormInstance()->buildForm([], $formState);

    $this->assertSame('TestCounty', $formState->get('committee_selected'));
  }

  public function testBuildFormSkipsInitialisationWhenReenterAlreadySet(): void {
    $this->configureBuildFormReenterMocks();
    $this->drupalUserMock->expects($this->never())->method('isNlpAdminUser');

    $formState = new FormState();
    $formState->set('reenter', TRUE);
    $formState->set('committee', 'TestCounty');
    $formState->set('page', 'displayUsers');
    $formState->set('hdOptions', []);

    $this->buildFormInstance()->buildForm([], $formState);
  }

  public function testBuildFormReturnsEmptyArrayAndAddsWarningWhenCountyEmpty(): void {
    $this->sessionDataMock->method('getCommittee')->willReturn('');
    $this->drupalUserMock->method('isNlpAdminUser')->willReturn(TRUE);
    $this->drupalUserMock->method('getUsers')->willReturn([]);
    $this->messengerMock->expects($this->once())->method('addWarning');

    $result = $this->buildFormInstance()->buildForm([], new FormState());

    $this->assertSame([], $result);
  }

  public function testBuildFormContainsUserFormAndSubmitOnDisplayUsersPage(): void {
    $this->configureBuildFormMocks();

    $formState = new FormState();
    $formState->set('reenter', TRUE);
    $formState->set('committee', 'TestCounty');
    $formState->set('page', 'displayUsers');
    $formState->set('hdOptions', []);

    $form = $this->buildFormInstance()->buildForm([], $formState);

    $this->assertArrayHasKey('user-form', $form);
    $this->assertArrayHasKey('submit', $form);
  }

  public function testBuildFormAttachesRequiredLibraries(): void {
    $this->configureBuildFormMocks();

    $form = $this->buildFormInstance()->buildForm([], new FormState());

    $this->assertContains('nlpservices/info-boxes', $form['#attached']['library']);
    $this->assertContains('nlpservices/nlp-table', $form['#attached']['library']);
    $this->assertContains('nlpservices/search-boxes', $form['#attached']['library']);
  }

  public function testBuildFormFiltersUsersBySearchNeedle(): void {
    $users = [1 => $this->baseUser(1), 2 => $this->baseUser(2)];
    $filtered = [1 => $this->baseUser(1)];

    $this->drupalUserMock->method('getUsers')->willReturn($users);
    $this->sessionDataMock->method('getCommittee')->willReturn('TestCounty');
    $this->sessionDataMock->method('getSavedHd')->willReturn('');
    $this->sessionDataMock->method('getSavedHdIndex')->willReturn(0);
    $this->searchBarMock->method('searchBar')->willReturn([]);
    $this->userDisplayMock->method('displayUsers')->willReturn([]);
    $this->searchBarMock->expects($this->once())
      ->method('searchInfoArray')
      ->with('Test', $users)
      ->willReturn($filtered);

    $formState = new FormState();
    $formState->set('reenter', TRUE);
    $formState->set('committee', 'TestCounty');
    $formState->set('page', 'displayUsers');
    $formState->set('hdOptions', []);
    $formState->set('search-needle', 'Test');

    $this->buildFormInstance()->buildForm([], $formState);

    $this->assertNull($formState->get('search-needle'));
  }

  public function testBuildFormFiltersUsersByHdWhenHdIsNotAll(): void {
    $users = [
      1 => $this->baseUser(1, '1'),
      2 => $this->baseUser(2, '2'),
    ];

    $this->drupalUserMock->method('getUsers')->willReturn($users);
    $this->sessionDataMock->method('getCommittee')->willReturn('TestCounty');
    $this->sessionDataMock->method('getSavedHd')->willReturn('1');
    $this->sessionDataMock->method('getSavedHdIndex')->willReturn(1);
    $this->searchBarMock->method('searchBar')->willReturn([]);
    $this->userDisplayMock->method('displayUsers')->willReturn([]);

    $formState = new FormState();
    $formState->set('reenter', TRUE);
    $formState->set('committee', 'TestCounty');
    $formState->set('page', 'displayUsers');
    $formState->set('hdOptions', []);

    $this->buildFormInstance()->buildForm([], $formState);

    $storedUsers = $formState->get('users');
    $this->assertArrayHasKey(1, $storedUsers);
    $this->assertArrayNotHasKey(2, $storedUsers);
  }

  // -------------------------------------------------------------------------
  // validateForm
  // -------------------------------------------------------------------------

  public function testValidateFormSearchSubmitReturnsWithoutSideEffects(): void {
    $this->userDisplayMock->expects($this->never())->method('validateUserSelection');
    $this->sessionDataMock->expects($this->never())->method('saveHdIndex');

    $formState = $this->createMock(FormStateInterface::class);
    $formState->method('getTriggeringElement')->willReturn(['#name' => 'search_submit']);

    $form = [];
    $this->buildFormInstance()->validateForm($form, $formState);
  }

  public function testValidateFormHdSelectSavesHdIndex(): void {
    $this->sessionDataMock->expects($this->once())->method('saveHdIndex')->with(3);

    $formState = $this->createMock(FormStateInterface::class);
    $formState->method('getTriggeringElement')->willReturn(['#name' => 'hd-select']);
    $formState->method('getValue')->with('hd-select')->willReturn(3);

    $form = [];
    $this->buildFormInstance()->validateForm($form, $formState);
  }

  public function testValidateFormDeleteSubmitSetsErrorWhenNoUsersSelected(): void {
    $this->userDisplayMock->method('validateUserSelection')->willReturn([]);

    $formState = $this->createMock(FormStateInterface::class);
    $formState->method('getTriggeringElement')->willReturn(['#name' => 'delete-submit']);
    $formState->method('getValue')->with('contacts')->willReturn([]);
    $formState->expects($this->once())
      ->method('setErrorByName')
      ->with('reminder_select', $this->anything());

    $form = [];
    $this->buildFormInstance()->validateForm($form, $formState);
  }

  public function testValidateFormDeleteSubmitStoresUserSelectionsOnValidSelection(): void {
    $selections = [['uid' => 5]];
    $this->userDisplayMock->method('validateUserSelection')->willReturn($selections);

    $captured = [];
    $formState = $this->createMock(FormStateInterface::class);
    $formState->method('getTriggeringElement')->willReturn(['#name' => 'delete-submit']);
    $formState->method('getValue')->with('contacts')->willReturn([]);
    $formState->method('set')->willReturnCallback(
      function ($key, $value) use (&$captured): void { $captured[$key] = $value; }
    );

    $form = [];
    $this->buildFormInstance()->validateForm($form, $formState);

    $this->assertSame($selections, $captured['userSelections']);
  }

  // -------------------------------------------------------------------------
  // submitForm
  // -------------------------------------------------------------------------

  public function testSubmitFormSearchSubmitStoresNeedle(): void {
    $formState = new FormState();
    $formState->setValue('search-needle', 'Smith');
    $formState->setTriggeringElement(['#name' => 'search_submit']);

    $form = [];
    $this->buildFormInstance()->submitForm($form, $formState);

    $this->assertSame('Smith', $formState->get('search-needle'));
    $this->assertTrue($formState->get('reenter'));
  }

  public function testSubmitFormDeleteSubmitDeletesNonAdminUsers(): void {
    $this->drupalUserMock->expects($this->once())->method('deleteUser')->with(7);
    $this->messengerMock->expects($this->once())->method('addStatus');

    $formState = new FormState();
    $formState->set('reenter', TRUE);
    $formState->set('userSelections', [['uid' => 7]]);
    $formState->set('users', [
      7 => ['uid' => 7, 'firstName' => 'Jane', 'lastName' => 'Doe', 'roles' => []],
    ]);
    $formState->setTriggeringElement(['#name' => 'delete-submit']);

    $form = [];
    $this->buildFormInstance()->submitForm($form, $formState);
  }

  public function testSubmitFormDeleteSubmitLoadsUserMissingFromFormState(): void {
    $this->drupalUserMock->method('getUserByUid')->with(7)
      ->willReturn(['uid' => 7, 'firstName' => 'Jane', 'lastName' => 'Doe', 'roles' => []]);
    $this->drupalUserMock->expects($this->once())->method('deleteUser')->with(7);
    $this->messengerMock->expects($this->once())->method('addStatus');

    $formState = new FormState();
    $formState->set('reenter', TRUE);
    $formState->set('userSelections', [['uid' => 7]]);
    $formState->setTriggeringElement(['#name' => 'delete-submit']);

    $form = [];
    $this->buildFormInstance()->submitForm($form, $formState);
  }

  public function testSubmitFormDeleteSubmitWarnsWhenUserNoLongerExists(): void {
    $this->drupalUserMock->method('getUserByUid')->with(7)->willReturn([]);
    $this->drupalUserMock->expects($this->never())->method('deleteUser');
    $this->messengerMock->expects($this->once())->method('addWarning');

    $formState = new FormState();
    $formState->set('reenter', TRUE);
    $formState->set('userSelections', [['uid' => 7]]);
    $formState->set('users', []);
    $formState->setTriggeringElement(['#name' => 'delete-submit']);

    $form = [];
    $this->buildFormInstance()->submitForm($form, $formState);
  }

  public function testSubmitFormDeleteSubmitSkipsAdminUsers(): void {
    $this->drupalUserMock->expects($this->never())->method('deleteUser');
    $this->messengerMock->expects($this->once())->method('addStatus');

    $formState = new FormState();
    $formState->set('reenter', TRUE);
    $formState->set('userSelections', [['uid' => 8]]);
    $formState->set('users', [
      8 => ['uid' => 8, 'firstName' => 'Admin', 'lastName' => 'User', 'roles' => ['administrator']],
    ]);
    $formState->setTriggeringElement(['#name' => 'delete-submit']);

    $form = [];
    $this->buildFormInstance()->submitForm($form, $formState);
  }

  public function testSubmitFormDeleteSubmitSkipsNlpAdminUsers(): void {
    $this->drupalUserMock->expects($this->never())->method('deleteUser');

    $formState = new FormState();
    $formState->set('reenter', TRUE);
    $formState->set('userSelections', [['uid' => 9]]);
    $formState->set('users', [
      9 => ['uid' => 9, 'firstName' => 'NlpAdmin', 'lastName' => 'User', 'roles' => ['nlp_admin']],
    ]);
    $formState->setTriggeringElement(['#name' => 'delete-submit']);

    $form = [];
    $this->buildFormInstance()->submitForm($form, $formState);
  }

  public function testSubmitFormDeleteSubmitDeletesOnlyNonAdminsFromMixedList(): void {
    $deleted = [];
    $this->drupalUserMock->method('deleteUser')
      ->willReturnCallback(function ($uid) use (&$deleted): void {
        $deleted[] = $uid;
      });

    $formState = new FormState();
    $formState->set('reenter', TRUE);
    $formState->set('userSelections', [['uid' => 10], ['uid' => 11]]);
    $formState->set('users', [
      10 => ['uid' => 10, 'firstName' => 'Alice', 'lastName' => 'Nl', 'roles' => []],
      11 => ['uid' => 11, 'firstName' => 'Bob',   'lastName' => 'Admin', 'roles' => ['administrator']],
    ]);
    $formState->setTriggeringElement(['#name' => 'delete-submit']);

    $form = [];
    $this->buildFormInstance()->submitForm($form, $formState);

    $this->assertSame([10], $deleted);
  }

  public function testSubmitFormSetsReenterAndCallsSetRebuild(): void {
    $formState = $this->getMockBuilder(FormState::class)
      ->onlyMethods(['setRebuild'])
      ->getMock();
    $formState->expects($this->once())->method('setRebuild');
    $formState->setValue('search-needle', '');
    $formState->setTriggeringElement(['#name' => 'search_submit']);

    $form = [];
    $this->buildFormInstance()->submitForm($form, $formState);

    $this->assertTrue($formState->get('reenter'));
  }

  // -------------------------------------------------------------------------
  // hdsWithUsers
  // -------------------------------------------------------------------------

  public function testHdsWithUsersReturnsEmptyArrayForNoUsers(): void {
    $result = $this->buildFormInstance()->hdsWithUsers([]);
    $this->assertSame([], $result);
  }

  public function testHdsWithUsersSkipsUnknownAndZeroHd(): void {
    $users = [
      $this->baseUser(1, 'Unknown'),
      $this->baseUser(2, 0),
      $this->baseUser(3, '1'),
    ];

    $result = $this->buildFormInstance()->hdsWithUsers($users);

    $this->assertNotContains('Unknown', $result);
    $this->assertNotContains('0', $result);
    $this->assertSame(['1'], $result);
  }

  public function testHdsWithUsersDeduplicatesHds(): void {
    $users = [
      $this->baseUser(1, '1'),
      $this->baseUser(2, '1'),
      $this->baseUser(3, '2'),
    ];

    $result = $this->buildFormInstance()->hdsWithUsers($users);

    $this->assertCount(2, $result);
  }

  // -------------------------------------------------------------------------
  // justUsersInHd
  // -------------------------------------------------------------------------

  public function testJustUsersInHdReturnsOnlyUsersMatchingHd(): void {
    $users = [
      1 => $this->baseUser(1, 1),
      2 => $this->baseUser(2, 2),
      3 => $this->baseUser(3, 1),
    ];

    $result = $this->buildFormInstance()->justUsersInHd($users, '1');

    $this->assertArrayHasKey(1, $result);
    $this->assertArrayHasKey(3, $result);
    $this->assertArrayNotHasKey(2, $result);
  }

  public function testJustUsersInHdMatchesASubdistrict(): void {
    $users = [
      1 => $this->baseUser(1, '4A'),
      2 => $this->baseUser(2, '4'),
      3 => $this->baseUser(3, '4B'),
    ];

    $result = $this->buildFormInstance()->justUsersInHd($users, '4A');

    $this->assertSame([1], array_keys($result));
  }

  public function testHdsWithUsersPutsSubdistrictsInNaturalOrder(): void {
    $users = [
      $this->baseUser(1, '10'),
      $this->baseUser(2, '4B'),
      $this->baseUser(3, '9'),
      $this->baseUser(4, '4A'),
    ];

    $this->assertSame(['4A', '4B', '9', '10'], $this->buildFormInstance()->hdsWithUsers($users));
  }

  public function testJustUsersInHdReturnsEmptyArrayWhenNoMatch(): void {
    $users = [1 => $this->baseUser(1, 2)];

    $result = $this->buildFormInstance()->justUsersInHd($users, '1');

    $this->assertSame([], $result);
  }

}
