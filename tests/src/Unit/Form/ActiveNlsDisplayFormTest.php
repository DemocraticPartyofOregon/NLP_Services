<?php

namespace Drupal\Tests\nlpservices\Unit\Form {

  use Drupal\Core\Form\FormState;
  use Drupal\Core\Form\FormStateInterface;
  use Symfony\Component\HttpFoundation\Request;
  use Drupal\nlpservices\ApiActivistCodes;
  use Drupal\nlpservices\ApiFolders;
  use Drupal\nlpservices\ApiMapRegions;
  use Drupal\nlpservices\ApiSurveyQuestion;
  use Drupal\nlpservices\NlpAwards;
  use Drupal\nlpservices\NlpConfiguration;
  use Drupal\nlpservices\NlpMatchbacks;
  use Drupal\nlpservices\NlpNls;
  use Drupal\nlpservices\NlpNlsListDisplay;
  use Drupal\nlpservices\NlpPaths;
  use Drupal\nlpservices\NlpReports;
  use Drupal\nlpservices\NlpSearchBar;
  use Drupal\nlpservices\NlpSessionData;
  use Drupal\nlpservices\NlpTurfAssignments;
  use Drupal\nlpservices\NlpTurfs;
  use Drupal\nlpservices\NlpVoters;
  use Drupal\nlpservices\Form\ActiveNlsDisplayForm;
  use Drupal\Core\Database\Connection;
  use Drupal\Core\File\FileSystemInterface;
  use Drupal\Tests\UnitTestCase;
  use Symfony\Component\HttpFoundation\RequestStack;

  class ActiveNlsDisplayFormTest extends UnitTestCase {

    private NlpReports $reportsMock;
    private NlpNls $nlsMock;
    private NlpTurfs $turfsMock;
    private NlpSearchBar $searchBarMock;
    private NlpNlsListDisplay $nlsListDisplayMock;
    private NlpAwards $awardsMock;
    private NlpSessionData $sessionDataMock;
    private ApiSurveyQuestion $apiSurveyQuestionMock;
    private ApiActivistCodes $apiActivistCodesMock;
    private RequestStack $requestStackMock;

    protected function setUp(): void {
      parent::setUp();
      $this->reportsMock           = $this->createMock(NlpReports::class);
      $this->nlsMock               = $this->createMock(NlpNls::class);
      $this->turfsMock             = $this->buildTurfsMock();
      $this->searchBarMock         = $this->createMock(NlpSearchBar::class);
      $this->nlsListDisplayMock    = $this->createMock(NlpNlsListDisplay::class);
      $this->awardsMock            = $this->createMock(NlpAwards::class);
      $this->sessionDataMock       = $this->createMock(NlpSessionData::class);
      // A site organized by county (Oregon) has no county filter.
      $this->sessionDataMock->method('setNewCounties')->willReturn([[], 0]);
      $this->sessionDataMock->method('limitHdOptions')->willReturnArgument(0);
      $this->apiSurveyQuestionMock = $this->createMock(ApiSurveyQuestion::class);
      $this->apiActivistCodesMock  = $this->createMock(ApiActivistCodes::class);
      $this->requestStackMock      = $this->createMock(RequestStack::class);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function buildForm(): ActiveNlsDisplayForm {
      return new ActiveNlsDisplayForm(
        $this->reportsMock,
        $this->nlsMock,
        $this->turfsMock,
        $this->searchBarMock,
        $this->nlsListDisplayMock,
        $this->awardsMock,
        $this->sessionDataMock,
        $this->apiSurveyQuestionMock,
        $this->apiActivistCodesMock,
        $this->requestStackMock,
      );
    }

    private function buildTurfsMock(): NlpTurfs {
      $connectionMock      = $this->createMock(Connection::class);
      $fileSystemMock      = $this->createMock(FileSystemInterface::class);
      $nlsMock             = $this->createMock(NlpNls::class);
      $pathsMock           = $this->createMock(NlpPaths::class);
      $votersMock          = $this->createMock(NlpVoters::class);
      $activistCodesMock   = $this->createMock(ApiActivistCodes::class);
      $configurationMock   = $this->createMock(NlpConfiguration::class);
      $reportsMock         = $this->createMock(NlpReports::class);
      $matchbacksMock      = $this->createMock(NlpMatchbacks::class);
      $foldersMock         = $this->createMock(ApiFolders::class);
      $mapRegionsMock      = $this->createMock(ApiMapRegions::class);
      $turfAssignmentsMock = $this->createMock(NlpTurfAssignments::class);
      return $this->getMockBuilder(NlpTurfs::class)
        ->setConstructorArgs([
          $connectionMock, $fileSystemMock, $nlsMock, $pathsMock,
          $votersMock, $activistCodesMock, $configurationMock, $reportsMock,
          $matchbacksMock, $foldersMock, $mapRegionsMock, $turfAssignmentsMock,
        ])
        ->onlyMethods(['getDoorCounts', 'setAllTurfsDelivered'])
        ->getMock();
    }

    // -------------------------------------------------------------------------
    // getFormId
    // -------------------------------------------------------------------------

    public function testBuildFormAddsHiddenFloatingSaveButton(): void {
      $this->sessionDataMock->method('getSavedHd')->willReturn('');
      $this->sessionDataMock->method('getHdOptions')->willReturn(['All']);
      $this->nlsMock->method('getNls')->willReturn([]);
      $this->nlsListDisplayMock->method('createTableArray')->willReturn([]);
      $this->requestStackMock->method('getCurrentRequest')->willReturn(Request::create('/active-nls'));

      $formState = new FormState();
      $formState->set('reenter', TRUE);
      $formState->set('committee', 'Denver');
      $formState->set('page', 'data_entry');

      $form = $this->buildForm()->buildForm([], $formState);

      // Same name as the other Save Changes buttons, so submitForm treats it identically.
      $this->assertSame('save_changes', $form['save-floating']['save']['#name']);
      $this->assertSame('submit', $form['save-floating']['save']['#type']);
      // The bar is hidden by CSS until unsaved-changes.js sees an edit.
      $this->assertSame('container', $form['save-floating']['#type']);
      $this->assertContains('nlp-floating-save', $form['save-floating']['#attributes']['class']);
      // Last element of the form, so the sticky bar sits after the table.
      $children = array_filter(array_keys($form), fn($key) => $key[0] !== '#');
      $this->assertSame('save-floating', end($children));
      $this->assertContains('nlpservices/unsaved-changes', $form['#attached']['library']);
    }

    public function testBuildFormHasOnlyTopAndFloatingSaveButtons(): void {
      $this->sessionDataMock->method('getSavedHd')->willReturn('');
      $this->sessionDataMock->method('getHdOptions')->willReturn(['All']);
      $this->nlsMock->method('getNls')->willReturn([]);
      $this->nlsListDisplayMock->method('createTableArray')->willReturn([]);
      $this->requestStackMock->method('getCurrentRequest')->willReturn(Request::create('/active-nls'));

      $formState = new FormState();
      $formState->set('reenter', TRUE);
      $formState->set('committee', 'Denver');
      $formState->set('page', 'data_entry');

      $form = $this->buildForm()->buildForm([], $formState);

      // No Save Changes button after the table; the floating bar covers that spot.
      $this->assertArrayNotHasKey('save', $form['nlsForm']);
      // unsaved-changes.js finds the top button by this class to color it after an edit.
      $this->assertContains('nlp-save-top', $form['options_row']['save-top']['#attributes']['class']);
      $this->assertSame('save_changes', $form['options_row']['save-top']['#name']);
    }

    public function testGetFormIdReturnsExpectedId(): void {
      $this->assertSame('nlpservices_active_nls_display_form', $this->buildForm()->getFormId());
    }

    // -------------------------------------------------------------------------
    // getProgress
    // -------------------------------------------------------------------------

    public function testGetProgressNoVotersReturnsZeroProgress(): void {
      $result = $this->buildForm()->getProgress(42, [], [42 => 7]);
      $this->assertSame(['attempts' => 0, 'contacts' => 0, 'voterCount' => 0], $result);
    }

    public function testGetProgressAddsDoorCountToVoterCounts(): void {
      $progress = [42 => ['voterCount' => 2, 'attempts' => 2, 'contacts' => 1]];
      $result = $this->buildForm()->getProgress(42, $progress, [42 => 5]);
      $this->assertSame(2, $result['voterCount']);
      $this->assertSame(2, $result['attempts']);
      $this->assertSame(1, $result['contacts']);
      $this->assertSame(5, $result['doorCount']);
    }

    public function testGetProgressNoTurfsGivesZeroDoorCount(): void {
      $progress = [42 => ['voterCount' => 2, 'attempts' => 0, 'contacts' => 0]];
      $result = $this->buildForm()->getProgress(42, $progress, []);
      $this->assertSame(0, $result['doorCount']);
    }

    // -------------------------------------------------------------------------
    // processAsk
    // -------------------------------------------------------------------------

    public function testProcessAskDropoutAppliesActivistCode(): void {
      $this->nlsMock->method('getNlsStatus')->willReturn(['asked' => 'Yes']);
      $this->awardsMock->method('nlParticipation');
      $this->apiSurveyQuestionMock->method('reportSurveyResponse');
      $this->apiActivistCodesMock->expects($this->once())
        ->method('setApiActivistCode')
        ->with($this->callback(fn($r) => $r['action'] === 'Apply' && $r['codeName'] === 'NLPDropoutAC'));
      $this->buildForm()->processAsk(42, 'Dropout');
    }

    public function testProcessAskPreviousDropoutRemovesActivistCode(): void {
      $this->nlsMock->method('getNlsStatus')->willReturn(['asked' => 'Dropout']);
      $this->awardsMock->method('nlParticipation');
      $this->apiSurveyQuestionMock->method('reportSurveyResponse');
      $this->apiActivistCodesMock->expects($this->once())
        ->method('setApiActivistCode')
        ->with($this->callback(fn($r) => $r['action'] === 'Remove' && $r['codeName'] === 'NLPDropoutAC'));
      $this->buildForm()->processAsk(42, 'Yes');
    }

    public function testProcessAskNeitherDropoutSkipsActivistCode(): void {
      $this->nlsMock->method('getNlsStatus')->willReturn(['asked' => 'Yes']);
      $this->awardsMock->method('nlParticipation');
      $this->apiSurveyQuestionMock->method('reportSurveyResponse');
      $this->apiActivistCodesMock->expects($this->never())->method('setApiActivistCode');
      $this->buildForm()->processAsk(42, 'Asked');
    }

    public function testProcessAskDashSkipsReportSurveyResponse(): void {
      $this->nlsMock->method('getNlsStatus')->willReturn(['asked' => 'Asked']);
      $this->awardsMock->method('nlParticipation');
      $this->apiSurveyQuestionMock->expects($this->never())->method('reportSurveyResponse');
      $this->buildForm()->processAsk(42, NlpNls::DASH);
    }

    // -------------------------------------------------------------------------
    // submitForm
    // -------------------------------------------------------------------------

    public function testSubmitFormSearchSubmitStoresNeedle(): void {
      $formStateMock = $this->createMock(FormStateInterface::class);
      $formStateMock->method('getTriggeringElement')->willReturn(['#name' => 'search_submit']);
      $formStateMock->method('getValue')->with('search-needle')->willReturn('Smith');
      $formStateMock->expects($this->once())
        ->method('set')
        ->with('search-needle', 'Smith');
      $form = [];
      $this->buildForm()->submitForm($form, $formStateMock);
    }

    public function testSubmitFormOtherElementDoesNotStoreNeedle(): void {
      $formStateMock = $this->createMock(FormStateInterface::class);
      $formStateMock->method('getTriggeringElement')->willReturn(['#name' => 'hd-select']);
      $formStateMock->expects($this->never())->method('set');
      $form = [];
      $this->buildForm()->submitForm($form, $formStateMock);
    }

  }

}
