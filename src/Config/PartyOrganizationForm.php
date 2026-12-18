<?php

namespace Drupal\nlpservices\Config;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\nlpservices\NlpConfiguration;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Selects how the state party is organized: by county, as in Oregon, or by
 * legislative district, as in North Dakota.  It sets the geographic levels
 * in the forms: committee, HD, precinct for a county organization;
 * committee, county, precinct for a legislative district organization.
 *
 * @noinspection PhpUnused
 */
class PartyOrganizationForm extends FormBase
{

  protected NlpConfiguration $nlpConfigurationObj;

  public function __construct(NlpConfiguration $nlpConfigurationObj)
  {
    $this->nlpConfigurationObj = $nlpConfigurationObj;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static
  {
    return new static(
      $container->get('nlpservices.configuration'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string
  {
    return 'nlpservices_party_organization_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array
  {
    $form['party_organization'] = [
      '#type' => 'radios',
      '#title' => $this->t('How is the state party organized?'),
      '#options' => [
        NlpConfiguration::ORGANIZED_BY_COUNTY => $this->t('By county (as in Oregon): each VoteBuilder committee is a county.'),
        NlpConfiguration::ORGANIZED_BY_LD => $this->t('By legislative district (as in North Dakota): each VoteBuilder committee is a legislative district, which can contain parts of several counties.'),
      ],
      '#default_value' => $this->nlpConfigurationObj->getPartyOrganization(),
      '#description' => $this->t('When the party is organized by legislative district, the lists of NLs, turfs
        and users are narrowed by county and precinct instead of by HD, and a coordinator can be assigned to
        the part of a county within the legislative district.'),
      '#required' => TRUE,
    ];

    $form['button_link'] = [
      '#markup' => '<a href="/admin/config/nlp_menu/nlp_conf" class="button">Go back</a>',
    ];

    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save configuration'),
      '#button_type' => 'primary',
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void
  {
    $organization = $form_state->getValue('party_organization');
    if ($organization !== NlpConfiguration::ORGANIZED_BY_LD) {
      $organization = NlpConfiguration::ORGANIZED_BY_COUNTY;
    }
    $this->nlpConfigurationObj->setPartyOrganization($organization);
    $this->messenger()->addStatus($this->t('The configuration options have been saved.'));
  }

}
