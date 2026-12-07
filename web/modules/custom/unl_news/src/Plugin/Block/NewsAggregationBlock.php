<?php

namespace Drupal\unl_news\Plugin\Block;

use Drupal\Core\Block\BlockBase;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Url;
use Drupal\Core\Render\RendererInterface;
use Drupal\views\Views;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\taxonomy\Entity\Term;
/**
 * Provides a News Aggregation block.
 *
 * @Block(
 *   id = "unl_news_aggregation",
 *   admin_label = @Translation("News Aggregation"),
 *   category = @Translation("Aggregated Content"),
 * )
 */
class NewsAggregationBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * The entity type manager service.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The renderer service.
   *
   * @var \Drupal\Core\Render\RendererInterface
   */
  protected $renderer;

  /**
   * Constructor.
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition, EntityTypeManagerInterface $entity_type_manager, RendererInterface $renderer) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->entityTypeManager = $entity_type_manager;
    $this->renderer = $renderer;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('entity_type.manager'),
      $container->get('renderer')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration() {
    return [
      'quantity' => 8,
      'tag' => [],
      'nebraska_today_tag' => [],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function blockForm($form, FormStateInterface $form_state) {

    $form['quantity'] = [
      '#type' => 'select',
      '#title' => $this->t('Items shown'),
      '#options' => [
        4 => '4',
        8 => '8',
        12 => '12',
        16 => '16',
      ],
      '#description' => $this->t('The number of news items to display.'),
      '#default_value' => $this->configuration['quantity'],
    ];

    $form['tag'] = [
      '#type' => 'entity_autocomplete_tagify',
      '#target_type' => 'taxonomy_term',
      '#title' => $this->t('Tag'),
      '#description' => $this->t('Tag to optionally filter the displayed news items.'),
      '#tags' => TRUE,
      '#selection_handler' => 'default:taxonomy_term',
      '#selection_settings' => [
        'target_bundles' => ['site_organization_tags'],
      ],
      '#multiple' => TRUE,
      '#autocomplete' => TRUE,
      '#default_value' => Term::loadMultiple($this->configuration['tag'] ?? []),
      '#autocreate' => FALSE,
    ];
    $form['nebraska_today_tags'] = [
      '#type' => 'entity_autocomplete_tagify',
      '#target_type' => 'taxonomy_term',
      '#title' => $this->t('Nebraska Today Tag'),
      '#description' => $this->t('Optionally filter displayed news items by Nebraska Today tags. This filter is only applicable when news articles have been imported to the site using the 
        <a href=":url" target="_blank" rel="noopener noreferrer">UNL News service</a>.', [
        ':url' => Url::fromRoute('unl_news.settings')->toString(),
      ]),
      '#tags' => TRUE,
      '#selection_handler' => 'default:taxonomy_term',
      '#selection_settings' => [
        'target_bundles' => ['nebraska_today_tags'],
      ],
      '#multiple' => TRUE,
      '#autocomplete' => TRUE,
      '#default_value' => Term::loadMultiple($this->configuration['nebraska_today_tag'] ?? []),
      '#autocreate' => FALSE,
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function blockSubmit($form, FormStateInterface $form_state) {
    $this->configuration['quantity'] = $form_state->getValue('quantity');
    $this->configuration['tag'] = !empty($form_state->getValue('tag')) ? array_column(json_decode($form_state->getValue('tag'), TRUE), 'entity_id') : [];
    $this->configuration['nebraska_today_tag'] = !empty($form_state->getValue('nebraska_today_tags')) ? array_column(json_decode($form_state->getValue('nebraska_today_tags'), TRUE), 'entity_id') : [];
  }

  /**
   * {@inheritdoc}
   */
  public function build() {
    // Load the news_recent view which will be augmented with items from the selected tags.
    $view = Views::getView('news_recent');
    if (!$view) {
      return [];
    }
    $selected_tags = array_filter(array_merge(
      (array) ($this->configuration['tag'] ?? []),
      (array) ($this->configuration['nebraska_today_tag'] ?? [])
    ));
    $view->selected_tags = $selected_tags ?: NULL;

    // Set the display ID.
    $display_id = 'block_1';
    $view->setDisplay($display_id);

    // Filter by selected tags.
    if ($selected_tags) {
      $node_storage = $this->entityTypeManager->getStorage('node');
      if ($node_storage) {
        $query = $view->getQuery();
        $join = $this->getViewsPluginManager('join')->createInstance('standard', [
          'table' => 'taxonomy_index',
          'left_table' => 'node_field_data',
          'left_field' => 'nid',
          'field' => 'nid',
          'type' => 'INNER',
        ]);

        $query->addTable('taxonomy_index', 'node_field_data', $join);
        $query->addWhere('taxonomy_filter_group', 'taxonomy_index.tid', $selected_tags, 'IN');
        $query->distinct = TRUE;
      }
    }

    // Set items per page from configuration.
    $view->setItemsPerPage($this->configuration['quantity']);

    // Execute and render the view.
    $view->preExecute();
    $view->execute();
    return $view->render();
  }


  /**
   * Helper function to get the Views plugin manager.
   *
   * @param string $type
   * The type of plugin manager to get (e.g., 'join', 'filter').
   *
   * @return \Drupal\Core\Plugin\PluginManagerInterface
   * The plugin manager.
   */
  protected function getViewsPluginManager(string $type) {
    return \Drupal::service('plugin.manager.views.' . $type);
  }
}
