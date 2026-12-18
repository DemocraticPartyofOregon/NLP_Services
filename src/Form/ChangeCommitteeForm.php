<?php

namespace Drupal\nlpservices\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\nlpservices\NlpConfiguration;
use Drupal\nlpservices\NlpSessionData;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lets an NLP admin change the committee they are managing.  The change persists
 * until they log out or change it again.
 *
 * @noinspection PhpUnused
 */
class ChangeCommitteeForm extends FormBase {
  protected NlpSessionData $sessionDataObj;
  protected NlpConfiguration $nlpConfigurationObj;

  public function __construct(NlpSessionData $sessionDataObj, NlpConfiguration $nlpConfigurationObj) {
    $this->sessionDataObj = $sessionDataObj;
    $this->nlpConfigurationObj = $nlpConfigurationObj;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): ChangeCommitteeForm|static
  {
    return new static(
      $container->get('nlpservices.session_data'),
      $container->get('nlpservices.configuration'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string
  {
    return 'change_committee_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array
  {
    $committee = $this->sessionDataObj->getCommittee();
    $committeeNames = $this->nlpConfigurationObj->getCommitteeNames();

    $form['current_committee'] = [
      '#markup' => '<h1>' . (empty($committee)
        ? $this->t('No committee is selected.')
        : $this->t('Currently managing @committee', ['@committee' => $committee])) . '</h1>',
    ];

    $form['committee_select'] = [
      '#type' => 'select',
      '#title' => $this->t('Change Committee'),
      '#options' => array_combine($committeeNames, $committeeNames),
      '#empty_option' => $this->t('Select Committee'),
      '#default_value' => in_array($committee, $committeeNames, TRUE) ? $committee : '',
      '#required' => TRUE,
      '#attributes' => ['aria-describedby' => 'committee-select-note'],
    ];

    // A plain paragraph rather than '#description', which the theme indents.
    $form['committee_select_note'] = [
      '#markup' => '<p id="committee-select-note">' . $this->t('Please select the committee that you want to access.  This change persists until you logout or change it again.') . '</p>',
    ];

    $form['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Change committee'),
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void
  {
    $committee = $form_state->getValue('committee_select');

    $this->sessionDataObj->set('Committee', $committee);
    $this->sessionDataObj->set('currentFolderId', 0);
    $this->sessionDataObj->set('currentHd', 0);
    $this->sessionDataObj->set('currentPct', '');

    $this->messenger()->addStatus($this->t('You are now managing @committee.', ['@committee' => $committee]));
    $form_state->setRedirect('nlpservices.manage_committee_menu');
  }

}
