<?php

declare(strict_types=1);

namespace Zloizaya\Yii2AiGateway\controllers;

use Zloizaya\Yii2AiGateway\components\AiGateway;
use Zloizaya\Yii2AiGateway\components\AiGatewayException;
use Zloizaya\Yii2AiGateway\models\ModelCache;
use Zloizaya\Yii2AiGateway\models\ProviderConfig;
use Zloizaya\Yii2AiGateway\models\ProviderOverrideForm;
use Zloizaya\Yii2AiGateway\models\RequestLog;
use Zloizaya\Yii2AiGateway\models\RequestLogSearch;
use Zloizaya\Yii2AiGateway\models\Setting;
use Zloizaya\Yii2AiGateway\models\SettingsForm;
use Zloizaya\Yii2AiGateway\models\SystemPrompt;
use Zloizaya\Yii2AiGateway\Module;
use Yii;
use yii\base\InvalidConfigException;
use yii\data\ActiveDataProvider;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\helpers\Json;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Админка ИИ-шлюза: системные промпты, журнал, каталог моделей, настройки.
 */
class AdminController extends Controller
{
    /** {@inheritdoc} */
    public function behaviors(): array
    {
        $permission = $this->module instanceof Module ? $this->module->permission : 'aigateway/manage';

        return [
            'verbs' => [
                'class' => VerbFilter::class,
                'actions' => [
                    'index' => ['GET'],
                    'prompts' => ['GET'],
                    'prompt-create' => ['GET', 'POST'],
                    'prompt-update' => ['GET', 'POST'],
                    'prompt-delete' => ['POST'],
                    'prompt-toggle' => ['POST'],
                    'prompt-set-default' => ['POST'],
                    'logs' => ['GET'],
                    'models' => ['GET'],
                    'models-refresh' => ['POST'],
                    'settings' => ['GET', 'POST'],
                ],
            ],
            'access' => [
                'class' => AccessControl::class,
                'rules' => [
                    [
                        'allow' => true,
                        'permissions' => [$permission],
                    ],
                ],
            ],
        ];
    }

    public function actionIndex(): Response
    {
        return $this->redirect(['prompts']);
    }

    /**
     * Список системных промптов.
     */
    public function actionPrompts(): string
    {
        $dataProvider = new ActiveDataProvider([
            'query' => SystemPrompt::find()->orderBy(['is_default' => SORT_DESC, 'id' => SORT_DESC]),
            'pagination' => ['pageSize' => 50],
        ]);

        return $this->render('prompts', [
            'tabs' => $this->tabs('prompts'),
            'dataProvider' => $dataProvider,
        ]);
    }

    public function actionPromptCreate(): string|Response
    {
        $model = new SystemPrompt();
        $model->is_active = 1;
        $model->is_default = 0;

        if ($model->load(Yii::$app->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', 'Системный промпт создан.');

            return $this->redirect(['prompts']);
        }

        return $this->render('prompt-create', [
            'tabs' => $this->tabs('prompts'),
            'model' => $model,
        ]);
    }

    public function actionPromptUpdate(int $id): string|Response
    {
        $model = $this->findPrompt($id);

        if ($model->load(Yii::$app->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', 'Системный промпт сохранён.');

            return $this->redirect(['prompts']);
        }

        return $this->render('prompt-update', [
            'tabs' => $this->tabs('prompts'),
            'model' => $model,
        ]);
    }

    public function actionPromptDelete(int $id): Response
    {
        $model = $this->findPrompt($id);
        $model->delete();
        Yii::$app->session->setFlash('success', 'Системный промпт удалён.');

        return $this->redirect(['prompts']);
    }

    public function actionPromptToggle(int $id): Response
    {
        $model = $this->findPrompt($id);
        $model->toggleActive();
        Yii::$app->session->setFlash('success', 'Статус промпта изменён.');

        return $this->redirect(['prompts']);
    }

    public function actionPromptSetDefault(int $id): Response
    {
        $model = $this->findPrompt($id);
        $model->makeDefault();
        Yii::$app->session->setFlash('success', 'Промпт «' . $model->name . '» назначен по умолчанию.');

        return $this->redirect(['prompts']);
    }

    /**
     * Журнал запросов с фильтрами и суммарными показателями.
     */
    public function actionLogs(): string
    {
        $queryParams = Yii::$app->request->queryParams;
        $searchModel = new RequestLogSearch();
        $dataProvider = $searchModel->search($queryParams);
        $summaryRaw = $searchModel->summary($queryParams);

        $providerOptions = [];
        foreach ($this->gateway()->providerRegistry()->getNames() as $name) {
            $providerOptions[$name] = $name;
        }
        try {
            $dbProviders = RequestLog::find()
                ->select('provider')
                ->distinct()
                ->orderBy(['provider' => SORT_ASC])
                ->column();
            foreach ($dbProviders as $provider) {
                $provider = (string)$provider;
                if ($provider !== '') {
                    $providerOptions[$provider] = $provider;
                }
            }
        } catch (\Throwable) {
            // Таблица журнала ещё не создана — фильтр покажет только провайдеров из конфига.
        }

        $summaryCards = [
            ['label' => 'Запросов', 'value' => (string)$summaryRaw['requests']],
            ['label' => 'Токены запроса', 'value' => number_format($summaryRaw['prompt_tokens'], 0, ',', ' ')],
            ['label' => 'Токены ответа', 'value' => number_format($summaryRaw['completion_tokens'], 0, ',', ' ')],
            ['label' => 'Всего токенов', 'value' => number_format($summaryRaw['total_tokens'], 0, ',', ' ')],
            ['label' => 'Стоимость', 'value' => number_format($summaryRaw['cost_rub'], 4, ',', ' ') . ' ₽'],
        ];

        return $this->render('logs', [
            'tabs' => $this->tabs('logs'),
            'searchModel' => $searchModel,
            'dataProvider' => $dataProvider,
            'providerOptions' => $providerOptions,
            'statusOptions' => RequestLog::getStatusOptions(),
            'summaryCards' => $summaryCards,
            'hasActiveFilters' => $searchModel->hasActiveFilters(),
        ]);
    }

    /**
     * Кэш каталога моделей по провайдеру.
     */
    public function actionModels(): string
    {
        $registry = $this->gateway()->providerRegistry();
        $infos = $this->gateway()->providers();
        $requested = trim((string)Yii::$app->request->get('provider', ''));
        if ($requested === '' || !isset($infos[$requested])) {
            $requested = $registry->getDefaultName();
        }
        if (!isset($infos[$requested]) && $infos !== []) {
            $first = array_key_first($infos);
            $requested = $first !== null ? (string)$first : '';
        }

        $dataProvider = new ActiveDataProvider([
            'query' => ModelCache::find()
                ->where(['provider' => $requested])
                ->orderBy(['model_id' => SORT_ASC]),
            'pagination' => ['pageSize' => 50],
        ]);

        $providerOptions = [];
        foreach ($infos as $name => $info) {
            $label = (string)($info['label'] ?? $name);
            if (!$info['enabled']) {
                $label .= ' (отключён)';
            }
            $providerOptions[$name] = $label;
        }

        return $this->render('models', [
            'tabs' => $this->tabs('models'),
            'providerName' => $requested,
            'providerInfo' => $infos[$requested] ?? null,
            'providerOptions' => $providerOptions,
            'dataProvider' => $dataProvider,
        ]);
    }

    /**
     * POST: обновить каталог моделей провайдера.
     */
    public function actionModelsRefresh(): Response
    {
        $provider = trim((string)Yii::$app->request->post('provider', ''));
        if ($provider === '') {
            Yii::$app->session->setFlash('error', 'Не указан провайдер для обновления каталога.');

            return $this->redirect(['models']);
        }

        try {
            $count = $this->gateway()->refreshModels($provider);
            Yii::$app->session->setFlash('success', 'Каталог обновлён: ' . $count . ' моделей.');
        } catch (AiGatewayException $e) {
            Yii::$app->session->setFlash('error', 'Не удалось обновить каталог: ' . $e->getMessage() . ' (' . $e->getErrorCode() . ')');
        } catch (\Throwable $e) {
            Yii::$app->session->setFlash('error', 'Не удалось обновить каталог: ' . $e->getMessage());
        }

        return $this->redirect(['models', 'provider' => $provider]);
    }

    /**
     * Настройки модуля и несекретные overrides провайдеров.
     */
    public function actionSettings(): string|Response
    {
        $gateway = $this->gateway();
        $infos = $gateway->providers();
        $rawOverrides = ProviderConfig::getRawOverrides();

        $settingsForm = new SettingsForm();
        $providerOptions = [];
        $providerForms = [];
        $keyInfos = [];

        foreach ($infos as $name => $info) {
            $name = (string)$name;
            $label = (string)($info['label'] ?? $name);
            $providerOptions[$name] = $label . ($info['enabled'] ? '' : ' (отключён)');

            $override = $rawOverrides[$name] ?? null;
            $form = new ProviderOverrideForm();
            $form->providerName = $name;
            $form->label = $label;
            $form->base_url = is_array($override) && trim((string)($override['base_url'] ?? '')) !== ''
                ? (string)$override['base_url']
                : (string)($info['base_url'] ?? '');
            $form->enabled = is_array($override) ? (bool)$override['enabled'] : (bool)($info['enabled'] ?? true);
            $form->supports_embeddings = is_array($override)
                ? (bool)$override['supports_embeddings']
                : (bool)($info['supports_embeddings'] ?? true);
            $extraJson = is_array($override) ? trim((string)($override['extra_json'] ?? '')) : '';
            if ($extraJson === '' && !empty($info['extra_headers']) && is_array($info['extra_headers'])) {
                $extraJson = Json::encode(
                    $info['extra_headers'],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT
                );
            }
            $form->extra_json = $extraJson !== '' ? $extraJson : null;
            $providerForms[$name] = $form;

            $keyInfos[$name] = [
                'mask' => (string)($info['api_key_mask'] ?? '—'),
                'source' => (string)($info['api_key_source'] ?? 'none'),
                'sourceLabel' => self::keySourceLabel((string)($info['api_key_source'] ?? 'none')),
                'configured' => (bool)($info['api_key_configured'] ?? false),
            ];
        }

        if (Yii::$app->request->isPost) {
            $post = Yii::$app->request->post();
            $settingsLoaded = $settingsForm->load($post);
            $providerPost = $post['ProviderOverride'] ?? [];
            if (is_array($providerPost)) {
                foreach ($providerForms as $name => $form) {
                    if (isset($providerPost[$name]) && is_array($providerPost[$name])) {
                        $form->setAttributes($providerPost[$name], false);
                    }
                }
            }

            $settingsValid = $settingsLoaded && $settingsForm->validate();
            $providersValid = true;
            foreach ($providerForms as $form) {
                if (!$form->validate()) {
                    $providersValid = false;
                }
            }
            if ($settingsValid && !array_key_exists($settingsForm->default_provider, $infos)) {
                $settingsForm->addError('default_provider', 'Неизвестный провайдер.');
                $settingsValid = false;
            }

            if ($settingsValid && $providersValid) {
                $saved = $settingsForm->save();
                foreach ($providerForms as $name => $form) {
                    if (!ProviderConfig::saveOverrides($name, $form->toSaveData())) {
                        $saved = false;
                    }
                }
                if ($saved) {
                    Yii::$app->session->setFlash('success', 'Настройки ИИ-шлюза сохранены.');

                    return $this->redirect(['settings']);
                }
                Yii::$app->session->setFlash('error', 'Не удалось сохранить настройки.');
            } else {
                Yii::$app->session->setFlash('error', 'Проверьте заполнение формы.');
            }
        } else {
            $settingsForm->loadFromArray(Setting::getAllValues());
        }

        return $this->render('settings', [
            'tabs' => $this->tabs('settings'),
            'settingsForm' => $settingsForm,
            'providerForms' => $providerForms,
            'keyInfos' => $keyInfos,
            'providerOptions' => $providerOptions,
        ]);
    }

    private function gateway(): AiGateway
    {
        $id = $this->module instanceof Module ? $this->module->gatewayComponent : 'aigateway';
        if (!Yii::$app->has($id)) {
            throw new InvalidConfigException('Компонент ИИ-шлюза «' . $id . '» не зарегистрирован.');
        }
        $gateway = Yii::$app->get($id);
        if (!$gateway instanceof AiGateway) {
            throw new InvalidConfigException('Компонент «' . $id . '» должен быть экземпляром ' . AiGateway::class . '.');
        }

        return $gateway;
    }

    private function findPrompt(int $id): SystemPrompt
    {
        $model = SystemPrompt::findOne($id);
        if ($model === null) {
            throw new NotFoundHttpException('Системный промпт не найден.');
        }

        return $model;
    }

    /**
     * Готовые пункты вкладок с классом активности.
     *
     * @return array<int, array{label: string, url: array<int|string, mixed>, class: string}>
     */
    private function tabs(string $activeTab): array
    {
        $items = [
            'prompts' => ['label' => 'Системные промпты', 'url' => ['prompts']],
            'logs' => ['label' => 'Журнал запросов', 'url' => ['logs']],
            'models' => ['label' => 'Каталог моделей', 'url' => ['models']],
            'settings' => ['label' => 'Настройки', 'url' => ['settings']],
        ];

        $result = [];
        foreach ($items as $key => $item) {
            $item['class'] = 'nav-link' . ($key === $activeTab ? ' active' : '');
            $result[] = $item;
        }

        return $result;
    }

    private static function keySourceLabel(string $source): string
    {
        return match ($source) {
            'env' => 'переменная окружения',
            'config' => 'файл конфигурации',
            'params' => 'params.php',
            default => 'не задан',
        };
    }
}
