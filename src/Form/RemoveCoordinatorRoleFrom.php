<?php

namespace Drupal\nlpservices\Form;

use Drupal;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\nlpservices\NlpSearchBar;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\nlpservices\NlpNls;
use Drupal\nlpservices\NlpCoordinators;
use Drupal\nlpservices\DrupalUser;
use Drupal\nlpservices\MagicWord;
use Drupal\nlpservices\NlpCoordinatorsListDisplay;
use Drupal\nlpservices\NlpSessionData;

/**
 * @noinspection PhpUnused
 */
class RemoveCoordinatorRoleFrom extends FormBase
{
  use UserCountyFilterTrait;

  
  protected NlpCoordinators $coordinatorsObj;
  protected NlpNls $nlsObj;
  protected DrupalUser $drupalUserObj;
  protected MagicWord $magicWordObj;
  protected NlpCoordinatorsListDisplay $coordinatorsListDisplayObj;
  protected NlpSessionData $sessionDataObj;
  protected NlpSearchBar $searchBarObj;

  public function __construct( NlpCoordinators $coordinatorsObj,NlpNls $nlsObj,DrupalUser $drupalUserObj,MagicWord $magicWordObj,
                               NlpCoordinatorsListDisplay $coordinatorsListDisplayObj, NlpSessionData $sessionDataObj, NlpSearchBar $searchBarObj )
  {
    $this->coordinatorsObj = $coordinatorsObj;
    $this->nlsObj = $nlsObj;
    $this->drupalUserObj = $drupalUserObj;
    $this->magicWordObj = $magicWordObj;
    $this->coordinatorsListDisplayObj = $coordinatorsListDisplayObj;
    $this->sessionDataObj = $sessionDataObj;
    $this->searchBarObj = $searchBarObj;
  }
  
  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): RemoveCoordinatorRoleFrom
  {
    return new static(
      $container->get('nlpservices.coordinators'),
      $container->get('nlpservices.nls'),
      $container->get('nlpservices.drupal_user'),
      $container->get('nlpservices.magic_word'),
      $container->get('nlpservices.coordinators_display'),
      $container->get('nlpservices.session_data'),
      $container->get('nlpservices.search_bar'),
    );
  }
  
  /**
   * {@inheritdoc}
   */
  public function getFormId(): string
  {
    return 'nlpservices_remove_coordinator_role_form';
  }
  
  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array
  {
    if(empty($form_state->get('reenter'))) {
      $form_state->set('reenter', TRUE);
      $form_state->set('scope','unknown');
      $committee = $this->sessionDataObj->getCommittee();
      if(empty($committee)) {
        $messenger = Drupal::messenger();
        $messenger->addWarning(t('The committee is not specified. Use the "Manage Committee" tab to select a committee.'));
        return [];
      }
      $form_state->set('committee',$committee);
      
      $hdOptions = $this->nlsObj->getHdList($committee);
      array_unshift($hdOptions , 'All');
      // A legislative district (North Dakota) is narrowed by county instead of by HD.
      $hdOptions = $this->sessionDataObj->limitHdOptions($hdOptions);
      $this->sessionDataObj->setNewDistricts($hdOptions);
    }
    
    $committee = $form_state->get('committee');
    
    $hdOptions = $this->sessionDataObj->getHdOptions();
    $currentHdIndex = $this->sessionDataObj->getSavedHdIndex();
    $form['options_display'] = [];  // Built below, once the county options are known.
    
   
    $form['manageCoordinators'] = [
      '#type' => 'fieldset',
      '#prefix' => '<div class="coordinator-option-box" id="selectbox-div">',
      '#suffix' => '</div>',
    ];

    /* --- Remove coordinator assignment --- */

    // Get all the coordinators assigned for this committee.
    $allAssignedCoordinators = $this->coordinatorsObj->getCoordinators($committee);
    $assignedCoordinators = [];
    foreach ($allAssignedCoordinators as $assignedCoordinator) {
      $mcid = $assignedCoordinator['mcid'];
      $assignedCoordinators[$mcid] = $assignedCoordinator;
      $assignedCoordinators[$mcid]['roles'] = [];
      $assignedCoordinators[$mcid]['uid'] = '';
      $coordinator = $this->drupalUserObj->getUserByMcid($mcid);
      if(!empty($coordinator)) {
        $assignedCoordinators[$mcid]['roles'] = $coordinator['roles'];
        $assignedCoordinators[$mcid]['uid'] = $coordinator['uid'];
      }
    }

    $coordinators = $this->drupalUserObj->getCoordinators($committee);

    $hd = $this->sessionDataObj->getSavedHd();
    if(!empty($hd)) {
      foreach ($coordinators as $mcid => $coordinator) {
        if(trim((string)$coordinator['hd']) !== $hd) {
          unset($coordinators[$mcid]);
        }
      }
    }
    [$coordinators, $countyOptions, $currentCountyIndex] = $this->filterUsersByCounty($this->nlsObj,
      $this->sessionDataObj, $committee, $coordinators);
    // The search bar stays first on the page; now it can have the county options.
    $form['options_display'] = $this->searchBarObj->searchBar($hdOptions, $currentHdIndex, [], 0,
      $countyOptions, $currentCountyIndex);

    $unassignedCoordinators = array_filter($coordinators, function ($mcid) use ($assignedCoordinators) {
      return !isset($assignedCoordinators[$mcid]);
    }, ARRAY_FILTER_USE_KEY);

    $needle = $form_state->get('search-needle');
    if(!empty($needle)) {
      $form_state->set('search-needle', NULL);
      $form_state->set('unassignedCoordinators',$unassignedCoordinators);
      $unassignedCoordinators = $this->searchBarObj->searchInfoArray($needle,$unassignedCoordinators);
    }
    
    $tableArray = $this->coordinatorsListDisplayObj->buildCoordinatorTableArray('remove', $unassignedCoordinators);

    $sort = (!empty($_GET['sort']))?$_GET['sort']:'';
    if(!empty($sort)) {
      $order = $_GET['order'];
      $this->coordinatorsListDisplayObj->sortNlsTable($tableArray,$sort,$order,'remove');
    }
    $form['manageCoordinators']['assignmentRemoval'] =
                  $this->coordinatorsListDisplayObj->buildCoordinatorsTable('remove',$tableArray);
    
    $form['submit'] = [
      '#type' => 'submit',
      '#name' => 'user_select',
      '#value' => t('Remove the coordinator role from the selected user accounts'),
    ];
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
      
      case 'hd-select':
        $currentHdIndex = $form_state->getValue($elementClicked);
        // The user changed the HD to display.
        $this->sessionDataObj->saveHdIndex($currentHdIndex);
        break;
      
      case 'user_select':
        $contacts = $form_state->getValue('contacts');
        $selections = $this->coordinatorsListDisplayObj->validateCoordinatorSelection($contacts);
        $form_state->set('selections',$selections);
        if(empty($selections)) {
          $form_state->setErrorByName('user_select',
            "You must select at least one volunteer from the list.");
          return;
        }
        
       
    }
  }
  
  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void
  {
    $form_state->set('reenter', TRUE);
    $form_state->setRebuild();  // form_state will persist.
    $triggeringElement = $form_state->getTriggeringElement();
    $elementClicked = $triggeringElement['#name'];
    switch ($elementClicked) {
      case 'hd-change':
        $newHdIndex = $form_state->getValue('hd-change');
        // The user changed the HD to display.
        $this->sessionDataObj->saveHdIndex($newHdIndex);
        return;
      case 'search_submit':
        $needle = $form_state->getValue('search-needle');
        $form_state->set('search-needle', $needle);
        return;
      
      case 'user_select':
        $selections = $form_state->get('selections');

        foreach($selections as $selection) {
          $mcid = $selection['mcid'];
          $coordinator = $this->drupalUserObj->getUserByMcid($mcid);
          $uid = $coordinator['uid'];

          $this->magicWordObj->removeCoordinatorRole($mcid);
          $this->drupalUserObj->removeNlpRoles($uid,[NLP_COORDINATOR_ROLE_ID,]);
        }
        
        
        break;
      
    }
  }
  
 
  /** * * * * * * * * * * * * * * * * * * * * * * * * * * * * * *
   * coordinatorCallback
   *
   * @param $form
   * @param $unused
   * @return array
   * @noinspection PhpUnusedParameterInspection
   * @noinspection PhpUnused
   */
  function selectboxCallback($form, $unused): array
  {
    return $form['manageCoordinators'];
  }
  
}


