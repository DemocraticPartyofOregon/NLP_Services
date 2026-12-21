<?php

namespace Drupal\nlpservices\Form;

use Drupal;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\nlpservices\NlpSearchBar;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\nlpservices\NlpConfiguration;
use Drupal\nlpservices\DrupalUser;
use Drupal\nlpservices\NlpNls;
use Drupal\nlpservices\NlpCredentialsEmail;
use Drupal\nlpservices\NlpUserDisplay;
use Drupal\nlpservices\NlpSessionData;
use Drupal\nlpservices\HouseDistrict;

/**
 * @noinspection PhpUnused
 */
class LoginCredentialsReminderForm extends FormBase
{
  use UserCountyFilterTrait;

  protected DrupalUser $drupalUser;
  protected NlpNls $nlsObj;
  protected NlpCredentialsEmail $credentialsEmailObj;
  protected NlpSearchBar $searchBarObj;
  protected NlpUserDisplay $userDisplayObj;
  protected NlpConfiguration $nlpConfigurationObj;
  protected NlpSessionData $nlpSessionDataObj;

  public function __construct(DrupalUser $drupalUser, NlpNls $nlsObj, NlpCredentialsEmail $credentialsEmailObj, NlpSearchBar $searchBarObj,
                              NlpUserDisplay $userDisplayObj, NlpConfiguration $nlpConfigurationObj, NlpSessionData $nlpSessionDataObj )
  {
    $this->drupalUser = $drupalUser;
    $this->nlsObj = $nlsObj;
    $this->credentialsEmailObj = $credentialsEmailObj;
    $this->searchBarObj = $searchBarObj;

    $this->userDisplayObj = $userDisplayObj;
    $this->nlpConfigurationObj = $nlpConfigurationObj;
    $this->nlpSessionDataObj = $nlpSessionDataObj;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): LoginCredentialsReminderForm
  {
    return new static(
      $container->get('nlpservices.drupal_user'),
      $container->get('nlpservices.nls'),
      $container->get('nlpservices.credentials_email'),
      $container->get('nlpservices.search_bar'),
      $container->get('nlpservices.user_display'),
      $container->get('nlpservices.configuration'),
      $container->get('nlpservices.session_data'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string
  {
    return 'nlpservices_login_credentials_reminder_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array
  {
    $messenger = Drupal::messenger();

    if (empty($form_state->get('reenter'))) {
      $form_state->set('reenter', TRUE);
      $form_state->set('page', 'displayUsers');
      $form_state->set('hd', 0);

      $committee = $this->nlpSessionDataObj->getCommittee();
      $form_state->set('committee',$committee);
      if(empty($committee)) {
        $messenger = Drupal::messenger();
        $messenger->addWarning(t('The committee is not specified. Use the "Manage Committee" tab
        to select a committee.'));
        return [];
      }

      $users = $this->drupalUser->getUsers($committee);
      $userCount = count($users);

      $hdOptions = $this->hdsWithUsers($users,'All');
      if($userCount<$this->drupalUser::USER_ALL_MAX ) {
        array_unshift($hdOptions , 'All');
      }
      // A legislative district (North Dakota) is narrowed by county instead of by HD.
      $hdOptions = $this->nlpSessionDataObj->limitHdOptions($hdOptions);
      $form_state->set('hdOptions',$hdOptions);

      $currentHdIndex = $this->nlpSessionDataObj->getSavedHdIndex();
      $form_state->set('currentHdIndex',$currentHdIndex);
    }

    $currentHdIndex = $form_state->get('currentHdIndex');
    $hdOptions = $form_state->get('hdOptions');
    // The saved index can come from another form's HD list.
    if (!isset($hdOptions[$currentHdIndex])) {
      $currentHdIndex = 0;
    }
    $currentHd = $hdOptions[$currentHdIndex] ?? 'All';
    $committee = $form_state->get('committee');

    $page = $form_state->get('page');
    $users = $this->addPrecincts($this->drupalUser->getUsers($committee), $committee);

    // Precinct choices are the precincts of the users in the selected HD, and
    // on a site organized by legislative district (North Dakota) in the
    // selected county, taken before any name search so an option's position
    // doesn't move.
    $hdUsers = $users;
    $this->hdsWithUsers($hdUsers, $currentHd);
    [$hdUsers, $countyOptions, $currentCountyIndex] = $this->filterUsersByCounty($this->nlsObj,
      $this->nlpSessionDataObj, $committee, $hdUsers);
    [$pctOptions, $currentPctIndex] = $this->precinctOptions($hdUsers);

    // The user selected a phrase to search, display all possible candidates.
    $needle = $form_state->get('search-needle');
    if(!empty($needle)) {
      $form_state->set('search-needle', NULL);
      $users = $this->searchBarObj->searchInfoArray($needle,$users);
    }

    // The user clicked a column to sort.
    $sort = (!empty($_GET['sort']))?$_GET['sort']:'';
    if(!empty($sort)) {
      $order = $_GET['order'];
      $this->userDisplayObj->sortUsers($users, $sort, $order, true );
    }

    $this->hdsWithUsers($users,$currentHd);  // Populate the HD field.
    if (!empty($currentCountyIndex)) {
      $users = array_intersect_key($users, $hdUsers);
    }
    if (!empty($currentPctIndex)) {
      $currentPct = (string) $pctOptions[$currentPctIndex];
      $users = array_filter($users, fn($user) => (string) $user['precinct'] === $currentPct);
    }
    $form_state->set('$users', $users);

    switch ($page) {
      case 'displayUsers':

        $form['options_display'] = $this->searchBarObj->searchBar($hdOptions, $currentHdIndex,
          $pctOptions, $currentPctIndex, $countyOptions, $currentCountyIndex);

        if(empty($users)) {
          $messenger->addError(t('No users selected'));
          break;
        }

        // Create the AJAX wrapper for updating the form changes.
        $form['user-form'] = [
          '#prefix' => '<div id="selectbox-div">',
          '#suffix' => '</div>',
          '#type' => 'fieldset',
          '#attributes' => [
            'style' => ['background-image:none;border:0px;padding:0px;margin:0px;background-color:rgb(255,255,255);'],
          ],
        ];

        $form['user-form']['user-table'] = $this->userDisplayObj->displayUsers( $users, true );

        $form['reminder_select'] = [
          '#type' => 'submit',
          '#name' => 'reminder_select',
          '#value' => t('Remind selected users of login credentials.'),
        ];
        break;
    }
    $form['#attached']['library'][] = 'nlpservices/nlp-table';
    $form['#attached']['library'][] = 'nlpservices/info-boxes';
    $form['#attached']['library'][] = 'nlpservices/search-boxes';
    $form['#attached']['library'][] = 'nlpservices/hint-note';
    $form['#attached']['library'][] = 'nlpservices/table-helper';
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void
  {
    $triggeringElement = $form_state->getTriggeringElement();
    $elementClicked = $triggeringElement['#name'];
    switch ($elementClicked) {
      case 'hd-select':
        $currentHdIndex = $form_state->getValue('hd-select');
        // The user changed the HD to display.
        $hdOptions = $form_state->get('hdOptions');
        $form_state->set('currentHdIndex',$currentHdIndex);
        $form_state->set('currentHd',$hdOptions[$currentHdIndex]);
        $this->nlpSessionDataObj->saveHdIndex($currentHdIndex);
        return;

      case 'reminder_select':
        $userSelections = $this->userDisplayObj->validateUserSelection($form_state->getValue('contacts'));
        $form_state->set('userSelections', $userSelections);
        if(empty($userSelections)) {
          $form_state->setErrorByName('reminder_select','You must select at least one NL to send an email.');
        }
    }



  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void
  {
    $messenger = Drupal::messenger();
    $form_state->set('reenter', TRUE);
    $form_state->setRebuild();
    $triggeringElement = $form_state->getTriggeringElement();
    $elementClicked = $triggeringElement['#name'];

    switch ($elementClicked) {

      case 'search_submit':
        $needle = $form_state->getValue('search-needle');
        $form_state->set('search-needle', $needle);
        return;

      case 'reminder_select':
        $userSelections = $form_state->get('userSelections');
        foreach($userSelections as $userSelection) {
          $uid = $userSelection['uid'];
          $user = $this->drupalUser->getUserByUid($uid);
          if(empty($user['email'])) {
            $messenger->addError($user['firstName'].' '.$user['lastName'].
              ' does not have an email address.');
            continue;
          }
          $mcid = $user['mcid'];
          if(empty($mcid)) {
            $messenger->addError($user['firstName'].' '.$user['lastName'].
              ' does not have the MCID field set and may not be a valid NL.');
            continue;
          }
          if(!$this->credentialsEmailObj->hasKnownLogin((int) $mcid)) {
            // Drupal keeps only a hash of the password, so without a saved
            // copy we don't know it and have nothing to remind the NL of.
            $messenger->addError($user['firstName'].' '.$user['lastName'].
              ' has no saved password, so no reminder was sent.  Set a new password for them in Manage Site User Accounts.');
            continue;
          }

          $name = ['@name' => $user['firstName'].' '.$user['lastName']];
          if($this->remindUserCredentials($user)) {
            $messenger->addStatus(t('A reminder email was sent to @name.', $name));
          } else {
            $messenger->addError(t('The reminder email to @name failed.', $name));
          }
        }
    }
  }

  /** * * * * * * * * * * * * * * * * * * * * * * * * * * * * * *
   * hdsWithUsers
   *
   * Return an array of HDs that have users in them, sorted in ascending order.
   *
   * @param $users - Array of Drupal users.
   * @param $selectedHd - Array of HDs to display.
   * @return array
   */
  function hdsWithUsers(&$users,$selectedHd): array
  {
    $hdOptions = $hdUsers = [];
    foreach ($users as $uid => $user) {
      if(!empty($user['hd'])) {
        if($selectedHd=='All' OR $selectedHd==$user['hd']) {
          $hdOptions[$user['hd']] = $user['hd'];
          $hdUsers[$uid] = $user;
        }
      }
    }
    $users = $hdUsers;
    return HouseDistrict::sortList(array_values($hdOptions));
  }

  /**
   * addPrecincts
   *
   * Drupal accounts don't hold a precinct, so take it from each user's NL record.
   * A user with no NL record gets an empty precinct.
   *
   * @param array $users - Array of Drupal users keyed by uid.
   * @param string $committee
   * @return array - The users with a 'precinct' field added.
   */
  private function addPrecincts(array $users, string $committee): array
  {
    $precincts = $this->nlsObj->getPrecinctsByMcid($committee);
    foreach ($users as $uid => $user) {
      $users[$uid]['precinct'] = $precincts[$user['mcid'] ?? ''] ?? '';
    }
    return $users;
  }

  /**
   * precinctOptions
   *
   * Builds the precinct select options ('All' first, then each precinct with
   * users, in natural order) and the selected index.  A stale index (e.g., the
   * precinct is not in the newly selected HD) falls back to 'All'.
   *
   * @param array $users - The users in the selected HD.
   * @return array - [$pctOptions, $currentPctIndex]
   */
  private function precinctOptions(array $users): array
  {
    $precincts = array_unique(array_filter(array_column($users, 'precinct'), 'strlen'));
    natcasesort($precincts);
    $pctOptions = array_merge(['All'], array_values($precincts));
    $currentPctIndex = $this->nlpSessionDataObj->getSavedPrecinctIndex();
    if (!isset($pctOptions[$currentPctIndex])) {
      $this->nlpSessionDataObj->savePrecinctIndex(0);
      $currentPctIndex = 0;
    }
    return [$pctOptions, $currentPctIndex];
  }

  /** * * * * * * * * * * * * * * * * * * * * * * * * * * * * * *
   * nlp_remindUserCredentials
   *
   * Email the specified user with their login credentials.
   *
   * @param $user - The Drupal user array.
   * @return bool
   */
  function remindUserCredentials($user): bool
  {
    $today = date("F j, Y, g:i a");
    $subject = 'Neighborhood Leader account login reminder'.' - '.$today;

    $messageTemplate = "<p>@nickname,</p>".
      "<p>The following information provides the credentials you need to access NLP Services for @committee</p>".
      '@nlpLogin'.
      '<p>Please contact me if you have any questions.<br>Thanks<br></p>'.
      '@coordinatorContactInfo';

    // The caller reports a failure as an error, with the NL's name.
    return $this->credentialsEmailObj->sendCredentialsEmail(
      (int) $user['mcid'], $messageTemplate, '', [], null, 'account_reminder', $subject, $user['email']
    );
  }

  /** * * * * * * * * * * * * * * * * * * * * * * * * * * * * * *
   * selectboxCallback
   *
   * @param $form
   * @param $unused
   * @return array
   * @noinspection PhpUnusedParameterInspection
   * @noinspection PhpUnused
   */
  function selectboxCallback($form, $unused): array
  {
    return $form['user-form'];
  }

}
