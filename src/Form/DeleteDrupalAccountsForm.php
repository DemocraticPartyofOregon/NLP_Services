<?php

namespace Drupal\nlpservices\Form;

use Drupal;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\TempStore\PrivateTempStoreFactory;
use Drupal\nlpservices\NlpSearchBar;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\nlpservices\DrupalUser;
use Drupal\nlpservices\NlpUserDisplay;
use Drupal\nlpservices\NlpSessionData;
use Drupal\nlpservices\NlpNls;

/**
 * @noinspection PhpUnused
 */
class DeleteDrupalAccountsForm extends FormBase
{
  use UserCountyFilterTrait;

  protected DrupalUser $drupalUser;
  protected NlpUserDisplay $userDisplayObj;
  protected NlpSearchBar $searchBarObj;
  protected PrivateTempStoreFactory $privateTempstoreObj;
  protected NlpSessionData $sessionDataObj;
  protected NlpNls $nlsObj;

  public function __construct(DrupalUser $drupalUser, NlpUserDisplay $userDisplayObj, NlpSearchBar $searchBarObj, PrivateTempStoreFactory $privateTempstoreObj,
                              NlpSessionData $sessionDataObj, NlpNls $nlsObj)
  {
    $this->drupalUser = $drupalUser;
    $this->userDisplayObj = $userDisplayObj;
    $this->searchBarObj = $searchBarObj;
    $this->privateTempstoreObj = $privateTempstoreObj;
    $this->sessionDataObj = $sessionDataObj;
    $this->nlsObj = $nlsObj;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): DeleteDrupalAccountsForm
  {
    return new static(
      $container->get('nlpservices.drupal_user'),
      $container->get('nlpservices.user_display'),
      $container->get('nlpservices.search_bar'),
      $container->get('tempstore.private'),
      $container->get('nlpservices.session_data'),
      $container->get('nlpservices.nls'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string
  {
    return 'nlpservices_delete_drupal_user_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array
  {

    if (empty($form_state->get('reenter'))) {
      $form_state->set('reenter', TRUE);

      $committee = $this->sessionDataObj->getCommittee();
      $form_state->set('committee',$committee);

      $form_state->set('page', 'displayUsers');
      if(!$this->drupalUser->isNlpAdminUser()) {
        $form_state->set('committee_selected',$committee);
      }

      $users = $this->drupalUser->getUsers($committee);
      $userCount = count($users);

      $hdOptions = $this->hdsWithUsers($users);
      if($userCount<$this->drupalUser::USER_ALL_MAX ) {
        array_unshift($hdOptions , 'All');
      }
      // A legislative district (North Dakota) is narrowed by county instead of by HD.
      $hdOptions = $this->sessionDataObj->limitHdOptions($hdOptions);
      $this->sessionDataObj->setNewDistricts($hdOptions);
      $form_state->set('hdOptions',$hdOptions);
    }

    $page = $form_state->get('page');
    $committee = $form_state->get('committee');
    if(empty($committee)) {
      $messenger = Drupal::messenger();
      $messenger->addWarning(t('The committee is not specified. Use the "Manage Committee" tab to select a committee.'));
      return [];
    }
    if ($page == 'displayUsers') {

      // The users in the selected HD.
      $this->sessionDataObj->getSavedHdIndex();  // Apply an hd_index query parameter before reading the HD.
      $currentHd = $this->sessionDataObj->getSavedHd();
      $users = $this->drupalUser->getUsers($committee);
      if(!empty($currentHd)) {
        $users = $this->justUsersInHd($users, $currentHd);
      }
      // On a site organized by legislative district (North Dakota), narrow the list to a county.
      [$users, $countyOptions, $currentCountyIndex] = $this->filterUsersByCounty($this->nlsObj,
        $this->sessionDataObj, $committee, $users);

      // A search needle was entered, display all possible matches.
      $needle = $form_state->get('search-needle');
      if(!empty($needle)) {
        $users = $this->drupalUser->getUsers($committee);
        $form_state->set('search-needle', NULL);
        $users = $this->searchBarObj->searchInfoArray($needle,$users);
      }

      // One of the columns was clicked to sort the table.
      $sort = (!empty($_GET['sort']))?$_GET['sort']:'';
      if(!empty($sort)) {
        $order = $_GET['order'];
        $_GET['sort'] = '';
        $unsortedUsers = $users;
        $this->userDisplayObj->sortUsers($unsortedUsers,$sort,$order,TRUE);
        $users = [];
        foreach($unsortedUsers as $unsortedUser) {
          $users[$unsortedUser['uid']] = $unsortedUser;
        }
      }

      $form_state->set('users',$users);

      $hdOptions = $form_state->get('hdOptions');
      $currentHdIndex = $this->sessionDataObj->getSavedHdIndex();
      $form['options_display'] = $this->searchBarObj->searchBar($hdOptions, $currentHdIndex, [], 0,
        $countyOptions, $currentCountyIndex);

      // Create the AJAX wrapper for updating the form changes.
      $form['user-form'] = [
        '#prefix' => '<div id="selectbox-div">',
        '#suffix' => '</div>',
        '#type' => 'fieldset',
        '#attributes' => [
          'style' => ['background-image:none;border:0px;padding:0px;margin:0px;background-color:rgb(255,255,255);'],
        ],
      ];
      $form['user-form']['user-table'] = $this->userDisplayObj->displayUsers($users);

      $form['submit'] = [
        '#type' => 'submit',
        '#name' => 'delete-submit',
        '#value' => t('Delete the selected user accounts'),
      ];
    }
    $form['#attached']['library'][] = 'nlpservices/info-boxes';
    $form['#attached']['library'][] = 'nlpservices/search-boxes';
    $form['#attached']['library'][] = 'nlpservices/hint-note';
    $form['#attached']['library'][] = 'nlpservices/table-helper';
    $form['#attached']['library'][] = 'nlpservices/nlp-table';
    $form['#attached']['library'][] = 'nlpservices/form-helper';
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

      case 'search_submit':
        return;

      case 'hd-select':
        $currentHdIndex = $form_state->getValue('hd-select');
        $this->sessionDataObj->saveHdIndex($currentHdIndex);
        return;

      case 'delete-submit':
        $userSelections = $this->userDisplayObj->validateUserSelection($form_state->getValue('contacts'));
        $form_state->set('userSelections', $userSelections);
        if(empty($userSelections)) {
          $form_state->setErrorByName('reminder_select','You must select at least one NL to send an email.');
        }
        break;
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void
  {
    $messenger = Drupal::messenger();
    $form_state->set('reenter', TRUE);
    $form_state->setRebuild();  // form_state will persist.

    $triggeringElement = $form_state->getTriggeringElement();
    $elementClicked = $triggeringElement['#name'];
    switch ($elementClicked) {

      case 'search_submit':
        $needle = $form_state->getValue('search-needle');
        $form_state->set('search-needle', $needle);
        break;

      case 'delete-submit':
        $userSelections = $form_state->get('userSelections');
        $users = $form_state->get('users') ?? [];
        foreach($userSelections as $userSelection) {
          $uid = $userSelection['uid'];
          // The user list in the form state can be missing or stale, so load the account if it isn't there.
          $user = $users[$uid] ?? $this->drupalUser->getUserByUid($uid);
          if (empty($user)) {
            $messenger->addWarning(t('The account with uid @uid no longer exists.', ['@uid' => $uid]));
            continue;
          }

          $admin = (in_array('administrator',$user['roles']) OR in_array('nlp_admin',$user['roles']));
          if ($admin) {
            $messenger->addStatus(t("An admin can't be deleted this way."));
          } else {
            $this->drupalUser->deleteUser($uid);
            $msg = 'The account for ' . $user['firstName'] . ' '
              . $user['lastName'] . ' was successfully deleted.';
            $messenger->addStatus(t($msg));
          }
        }
        break;
      }

   }

  /** * * * * * * * * * * * * * * * * * * * * * * * * * * * * * *
   * hdsWithUsers
   *
   * Create a list of HDs that have users in them, sorted in ascending order.
   *
   * @param array $users
   * @return array
   */
  function hdsWithUsers(array $users): array
  {
    $hdOptions = [];
    foreach ($users as $user) {
      $hd = (int)$user['hd']; // 'Unknown' casts to 0.
      if($hd==0) {continue;}
      $hdOptions[$hd] = $hd;
    }
    $hdOptions = array_values($hdOptions);
    asort($hdOptions);
    return $hdOptions;
  }

  /**
   * justUsersInHd
   *
   * Create an array of users in the specified HD.
   *
   * @param array $users - Array of user arrays.
   * @param int $selectedHd - The HD to display, 0 for users with an unknown HD.
   * @return array
   */
  function justUsersInHd(array $users, int $selectedHd): array
  {
    $hdUsers = [];
    foreach ($users as $uid => $user) {
      $hd = (int)$user['hd']; // 'Unknown' casts to 0.
      if($selectedHd===$hd) {
        $hdUsers[$uid] = $user;
      }
    }
    return $hdUsers;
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
