<?php

namespace Drupal\Tests\nlpservices\Unit\Form {

  use Drupal;
  use Drupal\Core\DependencyInjection\ContainerBuilder;
  use Drupal\Core\Form\FormStateInterface;
  use Drupal\Core\Messenger\MessengerInterface;
  use Drupal\nlpservices\DrupalUser;
  use Drupal\nlpservices\Form\LoginCredentialsReminderForm;
  use Drupal\nlpservices\NlpConfiguration;
  use Drupal\nlpservices\NlpCredentialsEmail;
  use Drupal\nlpservices\NlpNls;
  use Drupal\nlpservices\NlpSearchBar;
  use Drupal\nlpservices\NlpSessionData;
  use Drupal\nlpservices\NlpUserDisplay;
  use Drupal\Tests\UnitTestCase;

  class LoginCredentialsReminderFormTest extends UnitTestCase {

    private DrupalUser $drupalUserMock;
    private NlpNls $nlsObjMock;
    private NlpCredentialsEmail $credentialsEmailMock;
    private NlpSearchBar $searchBarMock;
    private NlpUserDisplay $userDisplayMock;
    private NlpConfiguration $nlpConfigurationMock;
    private NlpSessionData $nlpSessionDataMock;
    private MessengerInterface $messengerMock;
    /** What hasKnownLogin() returns: an account with a saved password. */
    private bool $knownLogin = TRUE;
    private bool $organizedByLd = FALSE;
    private array $countyResult = [[], 0];
    private string $savedCounty = '';

    protected function setUp(): void {
      parent::setUp();
      $this->drupalUserMock      = $this->createMock(DrupalUser::class);
      $this->nlsObjMock          = $this->createMock(NlpNls::class);
      $this->credentialsEmailMock = $this->createMock(NlpCredentialsEmail::class);
      $this->credentialsEmailMock->method('hasKnownLogin')->willReturnCallback(fn(): bool => $this->knownLogin);
      $this->searchBarMock       = $this->createMock(NlpSearchBar::class);
      $this->userDisplayMock     = $this->createMock(NlpUserDisplay::class);
      $this->nlpConfigurationMock = $this->createMock(NlpConfiguration::class);
      $this->nlpSessionDataMock  = $this->createMock(NlpSessionData::class);
      $this->nlpSessionDataMock->method('isOrganizedByLd')->willReturnCallback(fn(): bool => $this->organizedByLd);
      $this->nlpSessionDataMock->method('limitHdOptions')
        ->willReturnCallback(fn(array $hdOptions): array => $this->organizedByLd ? ['All'] : $hdOptions);
      $this->nlpSessionDataMock->method('setNewCounties')->willReturnCallback(fn(): array => $this->countyResult);
      $this->nlpSessionDataMock->method('getSavedCounty')->willReturnCallback(fn(): string => $this->savedCounty);
      $this->messengerMock       = $this->createMock(MessengerInterface::class);

      $container = new ContainerBuilder();
      $container->set('string_translation', $this->getStringTranslationStub());
      $container->set('messenger', $this->messengerMock);
      Drupal::setContainer($container);
    }

    protected function tearDown(): void {
      parent::tearDown();
      Drupal::setContainer(new ContainerBuilder());
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function buildForm(): LoginCredentialsReminderForm {
      $form = new LoginCredentialsReminderForm(
        $this->drupalUserMock,
        $this->nlsObjMock,
        $this->credentialsEmailMock,
        $this->searchBarMock,
        $this->userDisplayMock,
        $this->nlpConfigurationMock,
        $this->nlpSessionDataMock,
      );
      $form->setStringTranslation($this->getStringTranslationStub());
      return $form;
    }

    private function sampleUser(int $uid = 1): array {
      return [
        'uid'       => $uid,
        'firstName' => 'Jane',
        'lastName'  => 'Doe',
        'email'     => 'jane@example.com',
        'mcid'      => 10001,
        'hd'        => '32',
        'committee' => 'Denver',
        'userName'  => 'jane.doe',
        'phone'     => '555-1234',
      ];
    }

    // -------------------------------------------------------------------------
    // getFormId
    // -------------------------------------------------------------------------

    public function testGetFormIdReturnsExpectedId(): void {
      $this->assertSame(
        'nlpservices_login_credentials_reminder_form',
        $this->buildForm()->getFormId()
      );
    }

    // -------------------------------------------------------------------------
    // buildForm — first entry, no county → warning and empty array
    // -------------------------------------------------------------------------

    public function testBuildFormFirstEntryNoCountyAddsWarningAndReturnsEmptyArray(): void {
      $this->nlpSessionDataMock->method('getCommittee')->willReturn('');
      $this->messengerMock->expects($this->once())->method('addWarning');

      $formState = $this->createMock(FormStateInterface::class);
      $formState->method('get')->willReturnMap([['reenter', NULL]]);

      $result = $this->buildForm()->buildForm([], $formState);
      $this->assertSame([], $result);
    }

    // -------------------------------------------------------------------------
    // buildForm — first entry, county set → initialises hdOptions with 'All'
    //             when user count is below USER_ALL_MAX
    // -------------------------------------------------------------------------

    public function testBuildFormFirstEntryPrependsAllWhenUserCountBelowMax(): void {
      $users = [1 => $this->sampleUser(1)];

      $this->nlpSessionDataMock->method('getCommittee')->willReturn('Denver');
      $this->nlpSessionDataMock->method('getSavedHdIndex')->willReturn(0);
      $this->drupalUserMock->method('getUsers')->willReturn($users);
      $this->searchBarMock->method('searchBar')->willReturn([]);
      $this->userDisplayMock->method('displayUsers')->willReturn([]);

      $capturedHdOptions = NULL;
      $formState = $this->createMock(FormStateInterface::class);
      $formState->method('get')->willReturnMap([
        ['reenter',        NULL],
        ['currentHdIndex', 0],
        ['hdOptions',      ['All', '32']],
        ['committee',         'Denver'],
        ['page',           'displayUsers'],
        ['search-needle',  NULL],
      ]);
      $formState->method('set')
        ->willReturnCallback(function ($key, $value) use (&$capturedHdOptions) {
          if ($key === 'hdOptions') {
            $capturedHdOptions = $value;
          }
        });

      $this->buildForm()->buildForm([], $formState);
      $this->assertSame('All', reset($capturedHdOptions));
    }

    // -------------------------------------------------------------------------
    // buildForm — displayUsers page, no users → addError
    // -------------------------------------------------------------------------

    public function testBuildFormDisplayUsersPageNoUsersAddsError(): void {
      $this->drupalUserMock->method('getUsers')->willReturn([]);
      $this->searchBarMock->method('searchBar')->willReturn([]);
      $this->messengerMock->expects($this->once())->method('addError');

      $formState = $this->createMock(FormStateInterface::class);
      $formState->method('get')->willReturnMap([
        ['reenter',        TRUE],
        ['currentHdIndex', 0],
        ['hdOptions',      ['All']],
        ['committee',         'Denver'],
        ['page',           'displayUsers'],
        ['search-needle',  NULL],
      ]);

      $this->buildForm()->buildForm([], $formState);
    }

    // -------------------------------------------------------------------------
    // buildForm — displayUsers page, users present → renders table and submit
    // -------------------------------------------------------------------------

    public function testBuildFormDisplayUsersPageWithUsersRendersTableAndSubmitButton(): void {
      $users = [1 => $this->sampleUser(1)];

      $this->drupalUserMock->method('getUsers')->willReturn($users);
      $this->searchBarMock->method('searchBar')->willReturn(['#type' => 'select']);
      $this->userDisplayMock->method('displayUsers')->willReturn(['#type' => 'table']);

      $formState = $this->createMock(FormStateInterface::class);
      $formState->method('get')->willReturnMap([
        ['reenter',        TRUE],
        ['currentHdIndex', 0],
        ['hdOptions',      ['All', '32']],
        ['committee',         'Denver'],
        ['page',           'displayUsers'],
        ['search-needle',  NULL],
      ]);

      $result = $this->buildForm()->buildForm([], $formState);

      $this->assertArrayHasKey('user-form', $result);
      $this->assertArrayHasKey('reminder_select', $result);
      $this->assertSame('submit', $result['reminder_select']['#type']);
      $this->assertSame('reminder_select', $result['reminder_select']['#name']);
    }

    // -------------------------------------------------------------------------
    // buildForm — narrowing by precinct
    // -------------------------------------------------------------------------

    /**
     * Builds the display page for three users in HD 32 whose NL records are in
     * precincts "Westside 12", "Eastside 3" and "Westside 12", with the given
     * precinct index selected.  Returns [pctOptions passed to the search bar,
     * uids passed to the table].
     */
    private function buildWithPrecinctIndex(int $pctIndex): array {
      $users = [
        1 => ['mcid' => 101] + $this->sampleUser(1),
        2 => ['mcid' => 102] + $this->sampleUser(2),
        3 => ['mcid' => 103] + $this->sampleUser(3),
      ];
      $this->drupalUserMock->method('getUsers')->willReturn($users);
      $this->nlsObjMock->method('getPrecinctsByMcid')->with('Denver')
        ->willReturn([101 => 'Westside 12', 102 => 'Eastside 3', 103 => 'Westside 12']);
      $this->nlpSessionDataMock->method('getSavedPrecinctIndex')->willReturn($pctIndex);

      $captured = ['pctOptions' => NULL, 'uids' => NULL];
      $this->searchBarMock->method('searchBar')->willReturnCallback(
        function ($hdOptions, $hdIndex, $pctOptions, $pctIndex) use (&$captured) {
          $captured['pctOptions'] = $pctOptions;
          return [];
        });
      $this->userDisplayMock->method('displayUsers')->willReturnCallback(
        function ($users) use (&$captured) {
          $captured['uids'] = array_keys($users);
          return [];
        });

      $formState = $this->createMock(FormStateInterface::class);
      $formState->method('get')->willReturnMap([
        ['reenter',        TRUE],
        ['currentHdIndex', 0],
        ['hdOptions',      ['All', '32']],
        ['committee',         'Denver'],
        ['page',           'displayUsers'],
        ['search-needle',  NULL],
      ]);
      $this->buildForm()->buildForm([], $formState);
      return [$captured['pctOptions'], $captured['uids']];
    }

    public function testBuildFormOffersPrecinctsOfUsersWithAllFirst(): void {
      [$pctOptions, $uids] = $this->buildWithPrecinctIndex(0);
      $this->assertSame(['All', 'Eastside 3', 'Westside 12'], $pctOptions);
      $this->assertSame([1, 2, 3], $uids);
    }

    public function testBuildFormSelectedPrecinctNarrowsUsers(): void {
      [, $uids] = $this->buildWithPrecinctIndex(2);  // 'Westside 12'
      $this->assertSame([1, 3], $uids);
    }

    public function testBuildFormStalePrecinctIndexFallsBackToAll(): void {
      $this->nlpSessionDataMock->expects($this->once())->method('savePrecinctIndex')->with(0);
      [, $uids] = $this->buildWithPrecinctIndex(9);
      $this->assertSame([1, 2, 3], $uids);
    }

    public function testBuildFormInALegislativeDistrictNarrowsByCountyAndPrecinct(): void {
      // Users 1 and 3 are in Cass county, user 2 in Burleigh; Cass is selected.
      $this->organizedByLd = TRUE;
      $this->countyResult = [['All', 'Burleigh', 'Cass'], 2];
      $this->savedCounty = 'Cass';
      $this->nlsObjMock->method('getCountiesByMcid')->with('Denver')
        ->willReturn([101 => 'Cass', 102 => 'Burleigh', 103 => 'Cass']);
      $users = [
        1 => ['mcid' => 101] + $this->sampleUser(1),
        2 => ['mcid' => 102] + $this->sampleUser(2),
        3 => ['mcid' => 103] + $this->sampleUser(3),
      ];
      $this->drupalUserMock->method('getUsers')->willReturn($users);
      $this->nlsObjMock->method('getPrecinctsByMcid')
        ->willReturn([101 => 'Fargo 1', 102 => 'Bismarck 4', 103 => 'Fargo 2']);
      $this->nlpSessionDataMock->method('getCommittee')->willReturn('Denver');

      $captured = [];
      $this->searchBarMock->expects($this->once())->method('searchBar')->willReturnCallback(
        function (...$args) use (&$captured) {
          $captured['searchBar'] = $args;
          return [];
        });
      $this->userDisplayMock->method('displayUsers')->willReturnCallback(
        function ($users) use (&$captured) {
          $captured['uids'] = array_keys($users);
          return [];
        });

      $values = [];
      $formState = $this->createMock(FormStateInterface::class);
      $formState->method('set')->willReturnCallback(function ($key, $value) use (&$values, $formState) {
        $values[$key] = $value;
        return $formState;
      });
      $formState->method('get')->willReturnCallback(function ($key) use (&$values) {
        return $values[$key] ?? NULL;
      });

      $this->buildForm()->buildForm([], $formState);

      [$hdOptions, , $pctOptions, , $countyOptions, $countyIndex] = $captured['searchBar'];
      $this->assertSame(['All'], $hdOptions);
      $this->assertSame(['All', 'Burleigh', 'Cass'], $countyOptions);
      $this->assertSame(2, $countyIndex);
      $this->assertSame(['All', 'Fargo 1', 'Fargo 2'], $pctOptions);
      $this->assertSame([1, 3], $captured['uids']);
    }

    // -------------------------------------------------------------------------
    // buildForm — needle set → calls searchInfoArray and clears needle
    // -------------------------------------------------------------------------

    public function testBuildFormWithNeedleCallsSearchInfoArray(): void {
      $users = [1 => $this->sampleUser(1)];

      $this->drupalUserMock->method('getUsers')->willReturn($users);
      $this->searchBarMock->expects($this->once())
        ->method('searchInfoArray')
        ->with('Doe', $this->isType('array'))
        ->willReturn($users);
      $this->searchBarMock->method('searchBar')->willReturn([]);
      $this->userDisplayMock->method('displayUsers')->willReturn([]);

      $formState = $this->createMock(FormStateInterface::class);
      $formState->method('get')->willReturnMap([
        ['reenter',        TRUE],
        ['currentHdIndex', 0],
        ['hdOptions',      ['All', '32']],
        ['committee',         'Denver'],
        ['page',           'displayUsers'],
        ['search-needle',  'Doe'],
      ]);

      $this->buildForm()->buildForm([], $formState);
    }

    // -------------------------------------------------------------------------
    // buildForm — always attaches required libraries
    // -------------------------------------------------------------------------

    public function testBuildFormAttachesRequiredLibraries(): void {
      $this->drupalUserMock->method('getUsers')->willReturn([]);
      $this->searchBarMock->method('searchBar')->willReturn([]);

      $formState = $this->createMock(FormStateInterface::class);
      $formState->method('get')->willReturnMap([
        ['reenter',        TRUE],
        ['currentHdIndex', 0],
        ['hdOptions',      ['All']],
        ['committee',         'Denver'],
        ['page',           'displayUsers'],
        ['search-needle',  NULL],
      ]);

      $result = $this->buildForm()->buildForm([], $formState);

      foreach (['nlpservices/nlp-table', 'nlpservices/info-boxes', 'nlpservices/search-boxes', 'nlpservices/hint-note', 'nlpservices/table-helper'] as $lib) {
        $this->assertContains($lib, $result['#attached']['library']);
      }
    }

    // -------------------------------------------------------------------------
    // validateForm — hd-select saves hd index
    // -------------------------------------------------------------------------

    public function testValidateFormHdSelectSavesHdIndex(): void {
      $hdOptions = ['All', '32', '44'];

      $this->nlpSessionDataMock->expects($this->once())->method('saveHdIndex')->with(2);

      $formState = $this->createMock(FormStateInterface::class);
      $formState->method('getTriggeringElement')->willReturn(['#name' => 'hd-select']);
      $formState->method('getValue')->with('hd-select')->willReturn(2);
      $formState->method('get')->willReturnMap([['hdOptions', $hdOptions]]);

      $form = [];
      $this->buildForm()->validateForm($form, $formState);
    }

    // -------------------------------------------------------------------------
    // validateForm — reminder_select with no selections sets form error
    // -------------------------------------------------------------------------

    public function testValidateFormReminderSelectNoSelectionSetsError(): void {
      $this->userDisplayMock->method('validateUserSelection')->willReturn([]);

      $formState = $this->createMock(FormStateInterface::class);
      $formState->method('getTriggeringElement')->willReturn(['#name' => 'reminder_select']);
      $formState->method('getValue')->with('contacts')->willReturn([]);
      $formState->expects($this->once())->method('setErrorByName')
        ->with('reminder_select', $this->isType('string'));

      $form = [];
      $this->buildForm()->validateForm($form, $formState);
    }

    // -------------------------------------------------------------------------
    // validateForm — reminder_select with valid selections stores them
    // -------------------------------------------------------------------------

    public function testValidateFormReminderSelectWithSelectionsStoresSelections(): void {
      $selections = [['uid' => 1]];
      $this->userDisplayMock->method('validateUserSelection')->willReturn($selections);

      $formState = $this->createMock(FormStateInterface::class);
      $formState->method('getTriggeringElement')->willReturn(['#name' => 'reminder_select']);
      $formState->method('getValue')->with('contacts')->willReturn([1 => '1']);
      $formState->expects($this->once())->method('set')->with('userSelections', $selections);
      $formState->expects($this->never())->method('setErrorByName');

      $form = [];
      $this->buildForm()->validateForm($form, $formState);
    }

    // -------------------------------------------------------------------------
    // submitForm — always sets reenter and calls setRebuild
    // -------------------------------------------------------------------------

    public function testSubmitFormAlwaysSetsReenterAndCallsSetRebuild(): void {
      $formState = $this->createMock(FormStateInterface::class);
      $formState->method('getTriggeringElement')->willReturn(['#name' => 'search_submit']);
      $formState->method('getValue')->with('search-needle')->willReturn('');
      $formState->expects($this->atLeastOnce())->method('set')
        ->with($this->logicalOr($this->equalTo('reenter'), $this->equalTo('search-needle')), $this->anything());
      $formState->expects($this->once())->method('setRebuild');

      $form = [];
      $this->buildForm()->submitForm($form, $formState);
    }

    // -------------------------------------------------------------------------
    // submitForm — search_submit stores needle and returns early
    // -------------------------------------------------------------------------

    public function testSubmitFormSearchSubmitStoresNeedle(): void {
      $formState = $this->createMock(FormStateInterface::class);
      $formState->method('getTriggeringElement')->willReturn(['#name' => 'search_submit']);
      $formState->method('getValue')->with('search-needle')->willReturn('Smith');
      $formState->expects($this->atLeast(1))->method('set')
        ->willReturnCallback(function ($key, $value) {
          if ($key === 'search-needle') {
            $this->assertSame('Smith', $value);
          }
        });

      $this->drupalUserMock->expects($this->never())->method('getUserByUid');

      $form = [];
      $this->buildForm()->submitForm($form, $formState);
    }

    // -------------------------------------------------------------------------
    // submitForm — reminder_select sends email to each selected user
    // -------------------------------------------------------------------------

    public function testSubmitFormReminderSelectSendsEmailsToSelectedUsers(): void {
      $user = $this->sampleUser(1);
      $this->drupalUserMock->method('getUserByUid')->with(1)->willReturn($user);
      $this->credentialsEmailMock->expects($this->once())
        ->method('sendCredentialsEmail')
        ->with(10001, $this->isType('string'), '', [], null, 'account_reminder', $this->isType('string'), 'jane@example.com')
        ->willReturn(TRUE);
      $this->messengerMock->expects($this->once())->method('addStatus');

      $formState = $this->createMock(FormStateInterface::class);
      $formState->method('getTriggeringElement')->willReturn(['#name' => 'reminder_select']);
      $formState->method('get')->willReturnMap([
        ['userSelections', [['uid' => 1]]],
      ]);

      $form = [];
      $this->buildForm()->submitForm($form, $formState);
    }

    public function testSubmitFormReminderSelectReportsAFailedEmailAsAnError(): void {
      $user = $this->sampleUser(1);
      $this->drupalUserMock->method('getUserByUid')->with(1)->willReturn($user);
      $this->credentialsEmailMock->method('hasKnownLogin')->willReturn(TRUE);
      $this->credentialsEmailMock->method('sendCredentialsEmail')->willReturn(FALSE);
      $this->messengerMock->expects($this->never())->method('addStatus');
      $this->messengerMock->expects($this->once())->method('addError')
        ->with($this->callback(fn($message): bool => str_contains((string) $message, 'failed')));

      $formState = $this->createMock(FormStateInterface::class);
      $formState->method('getTriggeringElement')->willReturn(['#name' => 'reminder_select']);
      $formState->method('get')->willReturnMap([
        ['userSelections', [['uid' => 1]]],
      ]);

      $form = [];
      $this->buildForm()->submitForm($form, $formState);
    }

    // -------------------------------------------------------------------------
    // submitForm — reminder_select skips user with no email and adds error
    // -------------------------------------------------------------------------

    public function testSubmitFormReminderSelectSkipsUserWithNoEmail(): void {
      $user = $this->sampleUser(1);
      $user['email'] = '';

      $this->drupalUserMock->method('getUserByUid')->willReturn($user);
      $this->credentialsEmailMock->expects($this->never())->method('sendCredentialsEmail');
      $this->messengerMock->expects($this->once())->method('addError');

      $formState = $this->createMock(FormStateInterface::class);
      $formState->method('getTriggeringElement')->willReturn(['#name' => 'reminder_select']);
      $formState->method('get')->willReturnMap([
        ['userSelections', [['uid' => 1]]],
      ]);

      $form = [];
      $this->buildForm()->submitForm($form, $formState);
    }

    // -------------------------------------------------------------------------
    // submitForm — reminder_select skips user with no mcid and adds error
    // -------------------------------------------------------------------------

    public function testSubmitFormReminderSelectSkipsUserWithNoMcid(): void {
      $user = $this->sampleUser(1);
      $user['mcid'] = 0;

      $this->drupalUserMock->method('getUserByUid')->willReturn($user);
      $this->credentialsEmailMock->expects($this->never())->method('sendCredentialsEmail');
      $this->messengerMock->expects($this->once())->method('addError');

      $formState = $this->createMock(FormStateInterface::class);
      $formState->method('getTriggeringElement')->willReturn(['#name' => 'reminder_select']);
      $formState->method('get')->willReturnMap([
        ['userSelections', [['uid' => 1]]],
      ]);

      $form = [];
      $this->buildForm()->submitForm($form, $formState);
    }

    // -------------------------------------------------------------------------
    // submitForm — reminder_select reports failure when sendEmail returns false
    // -------------------------------------------------------------------------

    public function testSubmitFormReminderSelectReportsFailureWhenSendEmailFails(): void {
      $user = $this->sampleUser(1);
      $this->drupalUserMock->method('getUserByUid')->willReturn($user);
      $this->credentialsEmailMock->method('sendCredentialsEmail')->willReturn(FALSE);
      $this->messengerMock->expects($this->atLeastOnce())->method('addError');

      $formState = $this->createMock(FormStateInterface::class);
      $formState->method('getTriggeringElement')->willReturn(['#name' => 'reminder_select']);
      $formState->method('get')->willReturnMap([
        ['userSelections', [['uid' => 1]]],
      ]);

      $form = [];
      $this->buildForm()->submitForm($form, $formState);
    }

    // -------------------------------------------------------------------------
    // remindUserCredentials — lets NlpCredentialsEmail resolve the NL's own
    // assigned coordinator (falling back to the NLP Admin) instead of signing
    // off as the currently logged-in admin, and uses a distinct subject line
    // -------------------------------------------------------------------------

    public function testSubmitFormReminderSelectDefersCoordinatorResolutionAndUsesReminderSubject(): void {
      $user = $this->sampleUser(1);
      $this->drupalUserMock->method('getUserByUid')->willReturn($user);

      $capturedCoordinator = 'unset';
      $capturedSubject = '';
      $capturedTo = '';
      $this->credentialsEmailMock->method('sendCredentialsEmail')
        ->willReturnCallback(function ($mcid, $template, $note, $miniVan, $coordinator, $mailKey, $subject, $to)
          use (&$capturedCoordinator, &$capturedSubject, &$capturedTo) {
            $capturedCoordinator = $coordinator;
            $capturedSubject = $subject;
            $capturedTo = $to;
            return TRUE;
          });

      $formState = $this->createMock(FormStateInterface::class);
      $formState->method('getTriggeringElement')->willReturn(['#name' => 'reminder_select']);
      $formState->method('get')->willReturnMap([
        ['userSelections', [['uid' => 1]]],
      ]);

      $form = [];
      $this->buildForm()->submitForm($form, $formState);

      // NULL means "resolve the NL's assigned coordinator automatically, falling back
      // to the NLP Admin if none is assigned" — see NlpCredentialsEmail::sendCredentialsEmail().
      $this->assertNull($capturedCoordinator);
      $this->assertStringContainsString('account login reminder', $capturedSubject);
      // The reminder must go to the Drupal account's own email (what the admin sees in the
      // selection table), not whatever nlp_nls happens to have on file for the NL.
      $this->assertSame('jane@example.com', $capturedTo);
    }


    public function testSubmitFormReminderSelectSendsNothingWithoutASavedPassword(): void {
      $this->knownLogin = FALSE;
      $this->drupalUserMock->method('getUserByUid')->willReturn($this->sampleUser(1));

      $this->credentialsEmailMock->expects($this->never())->method('sendCredentialsEmail');
      $this->messengerMock->expects($this->once())->method('addError')
        ->with($this->stringContains('has no saved password'));

      $formState = $this->createMock(FormStateInterface::class);
      $formState->method('getTriggeringElement')->willReturn(['#name' => 'reminder_select']);
      $formState->method('get')->willReturnMap([
        ['userSelections', [['uid' => 1]]],
      ]);

      $form = [];
      $this->buildForm()->submitForm($form, $formState);
    }

  }

}
