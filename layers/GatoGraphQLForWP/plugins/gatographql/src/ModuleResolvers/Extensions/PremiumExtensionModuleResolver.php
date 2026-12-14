<?php

declare(strict_types=1);

namespace GatoGraphQL\GatoGraphQL\ModuleResolvers\Extensions;

use GatoGraphQL\GatoGraphQL\Plugin;

class PremiumExtensionModuleResolver extends AbstractExtensionModuleResolver
{
    use PremiumExtensionModuleResolverTrait;

    public const AUTOMATION = Plugin::NAMESPACE . '\\extensions\\automation';
    public const BRICKS = Plugin::NAMESPACE . '\\extensions\\bricks';
    public const CHATGPT_TRANSLATION = Plugin::NAMESPACE . '\\extensions\\chatgpt-translation';
    public const CLAUDE_TRANSLATION = Plugin::NAMESPACE . '\\extensions\\claude-translation';
    public const DEEPL = Plugin::NAMESPACE . '\\extensions\\deepl';
    public const DEEPSEEK_TRANSLATION = Plugin::NAMESPACE . '\\extensions\\deepseek-translation';
    public const ELEMENTOR = Plugin::NAMESPACE . '\\extensions\\elementor';
    public const EVENTS_MANAGER = Plugin::NAMESPACE . '\\extensions\\events-manager';
    public const FLUENTCART = Plugin::NAMESPACE . '\\extensions\\fluentcart';
    public const GEMINI_TRANSLATION = Plugin::NAMESPACE . '\\extensions\\gemini-translation';
    public const GOOGLE_TRANSLATE = Plugin::NAMESPACE . '\\extensions\\google-translate';
    public const JETENGINE_CCTS = Plugin::NAMESPACE . '\\extensions\\jetengine-ccts';
    public const MISTRALAI_TRANSLATION = Plugin::NAMESPACE . '\\extensions\\mistralai-translation';
    public const MULTILINGUALPRESS = Plugin::NAMESPACE . '\\extensions\\multilingualpress';
    public const OPENROUTER_TRANSLATION = Plugin::NAMESPACE . '\\extensions\\openrouter-translation';
    public const POLYLANG = Plugin::NAMESPACE . '\\extensions\\polylang';
    public const SELF_HOSTED_LLM_TRANSLATION = Plugin::NAMESPACE . '\\extensions\\self-hosted-llm-translation';
    public const TRANSLATION = Plugin::NAMESPACE . '\\extensions\\translation';
    public const WOOCOMMERCE = Plugin::NAMESPACE . '\\extensions\\woocommerce';
    public const WPML = Plugin::NAMESPACE . '\\extensions\\wpml';

    /**
     * @return string[]
     */
    public function getModulesToResolve(): array
    {
        return [
            self::AUTOMATION,
            self::BRICKS,
            self::CHATGPT_TRANSLATION,
            self::CLAUDE_TRANSLATION,
            self::DEEPL,
            self::DEEPSEEK_TRANSLATION,
            self::ELEMENTOR,
            self::EVENTS_MANAGER,
            self::FLUENTCART,
            self::GEMINI_TRANSLATION,
            self::GOOGLE_TRANSLATE,
            self::JETENGINE_CCTS,
            self::MISTRALAI_TRANSLATION,
            self::MULTILINGUALPRESS,
            self::OPENROUTER_TRANSLATION,
            self::POLYLANG,
            self::SELF_HOSTED_LLM_TRANSLATION,
            self::TRANSLATION,
            self::WOOCOMMERCE,
            self::WPML,
        ];
    }

    public function getName(string $module): string
    {
        return match ($module) {
            self::AUTOMATION => \__('Automation', 'gatographql'),
            self::BRICKS => \__('Bricks', 'gatographql'),
            self::CHATGPT_TRANSLATION => \__('ChatGPT Translation', 'gatographql'),
            self::CLAUDE_TRANSLATION => \__('Claude Translation', 'gatographql'),
            self::DEEPL => \__('DeepL', 'gatographql'),
            self::DEEPSEEK_TRANSLATION => \__('DeepSeek', 'gatographql'),
            self::ELEMENTOR => \__('Elementor', 'gatographql'),
            self::EVENTS_MANAGER => \__('Events Manager', 'gatographql'),
            self::FLUENTCART => \__('FluentCart', 'gatographql'),
            self::GEMINI_TRANSLATION => \__('Gemini Translation', 'gatographql'),
            self::GOOGLE_TRANSLATE => \__('Google Translate', 'gatographql'),
            self::JETENGINE_CCTS => \__('JetEngine CCTs', 'gatographql'),
            self::MISTRALAI_TRANSLATION => \__('Mistral AI Translation', 'gatographql'),
            self::MULTILINGUALPRESS => \__('MultilingualPress', 'gatographql'),
            self::OPENROUTER_TRANSLATION => \__('OpenRouter Translation', 'gatographql'),
            self::POLYLANG => \__('Polylang', 'gatographql'),
            self::SELF_HOSTED_LLM_TRANSLATION => \__('Self-Hosted LLM Translation', 'gatographql'),
            self::TRANSLATION => \__('Translation', 'gatographql'),
            self::WOOCOMMERCE => \__('WooCommerce', 'gatographql'),
            self::WPML => \__('WPML', 'gatographql'),
            default => $module,
        };
    }

    public function getDescription(string $module): string
    {
        return match ($module) {
            self::AUTOMATION => \__('Use GraphQL to automate tasks in your app: Execute queries when some event happens, chain queries, and schedule and trigger queries via WP-Cron. (The Internal GraphQL Server extension is required).', 'gatographql'),
            self::BRICKS => \__('Integration with plugin "Bricks", adding fields to parse and update data in Bricks pages and templates.', 'gatographql'),
            self::CHATGPT_TRANSLATION => \__('Translate content to multiple languages using the ChatGPT API.', 'gatographql'),
            self::CLAUDE_TRANSLATION => \__('Translate content to multiple languages using the Claude API.', 'gatographql'),
            self::DEEPL => \__('Translate content to multiple languages using the DeepL API.', 'gatographql'),
            self::DEEPSEEK_TRANSLATION => \__('Translate content to multiple languages using the DeepSeek API.', 'gatographql'),
            self::ELEMENTOR => \__('Integration with plugin "Elementor", adding fields to parse and update data in Elementor pages and templates.', 'gatographql'),
            self::EVENTS_MANAGER => \__('Integration with plugin "Events Manager", adding fields to the schema to fetch event data.', 'gatographql'),
            self::FLUENTCART => \__('Integration with FluentCart, to fetch store data: products, orders, customers, subscriptions and more.', 'gatographql'),
            self::GEMINI_TRANSLATION => \__('Translate content to multiple languages using the Gemini API.', 'gatographql'),
            self::GOOGLE_TRANSLATE => \__('Translate content to multiple languages using the Google Translate API.', 'gatographql'),
            self::JETENGINE_CCTS => \__('Integration with plugin "JetEngine", adding fields to the schema to fetch Custom Content Type data.', 'gatographql'),
            self::MISTRALAI_TRANSLATION => \__('Translate content to multiple languages using the Mistral AI API.', 'gatographql'),
            self::MULTILINGUALPRESS => \__('Integration with plugin "MultilingualPress", adding fields to the schema to fetch multilingual data.', 'gatographql'),
            self::OPENROUTER_TRANSLATION => \__('Translate content to multiple languages using the OpenRouter API.', 'gatographql'),
            self::POLYLANG => \__('Integration with plugin "Polylang", adding fields to the schema to fetch multilingual data.', 'gatographql'),
            self::SELF_HOSTED_LLM_TRANSLATION => \__('Translate content to multiple languages using a Self-Hosted LLM provider.', 'gatographql'),
            self::TRANSLATION => \__('Translate content to multiple languages using any provider\'s API.', 'gatographql'),
            self::WOOCOMMERCE => \__('Integration with WooCommerce, to fetch and mutate product data.', 'gatographql'),
            self::WPML => \__('Integration with plugin "WPML", adding fields to the schema to fetch multilingual data.', 'gatographql'),
            default => parent::getDescription($module),
        };
    }
}
