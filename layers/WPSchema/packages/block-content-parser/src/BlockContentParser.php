<?php

declare(strict_types=1);

namespace PoPWPSchema\BlockContentParser;

use DOMNode;
use PoPWPSchema\BlockContentParser\Exception\BlockContentParserException;
use PoPCMSSchema\CustomPosts\TypeAPIs\CustomPostTypeAPIInterface;
use PoPWPSchema\BlockContentParser\ObjectModels\BlockContentParserPayload;
use PoP\ComponentModel\StaticHelpers\MethodHelpers;
use PoP\DOMCrawler\Crawler;
use PoP\Root\App;
use PoP\Root\Services\AbstractBasicService;
use stdClass;
use Throwable;
use WP_Block;
use WP_Block_Type;
use WP_Block_Type_Registry;
use WP_Error;
use WP_Post;

use function array_key_exists;
use function function_exists;
use function get_block_bindings_source;
use function get_block_bindings_supported_attributes;
use function get_object_vars;
use function get_post;
use function get_post_type;
use function has_blocks;
use function is_array;
use function is_numeric;
use function is_string;
use function parse_blocks;
use function trim;
use function array_map;
use function in_array;
use function __;
use function join;
use function sprintf;
use function array_values;
use function array_filter;
use function array_merge;
use function str_replace;
use function strtolower;
use function iterator_to_array;

/**
 * This class is based on class `ContentParser`
 * from project `Automattic/vip-block-data-api`,
 * released under `v1.0.0`, with the parsing fixes
 * released up to `v1.4.12` integrated.
 *
 * @see https://github.com/Automattic/vip-block-data-api/blob/585e000e9fa2388e2c4039bde6dd324620ab0ff9/src/parser/content-parser.php
 * @see https://github.com/Automattic/vip-block-data-api/blob/9f0a86db300fd37555bb76843f0662bd1c4f0dfb/src/parser/content-parser.php
 * @see https://github.com/Automattic/vip-block-data-api/tree/1.4.12
 */
class BlockContentParser extends AbstractBasicService implements BlockContentParserInterface
{
    /**
     * The block that HTML outside of any block is, as the editor shows it:
     * the Classic block. `parse_blocks()` gives such HTML no name at all.
     */
    private const FREEFORM_BLOCK_NAME = 'core/freeform';

    /**
     * The block that references a synced pattern (formerly
     * "reusable block"), stored as a `wp_block` post
     */
    private const SYNCED_PATTERN_BLOCK_NAME = 'core/block';

    /**
     * The block attributes that can be bound to a source, by block,
     * for WordPress versions before 6.9, which has no function
     * `get_block_bindings_supported_attributes()`
     *
     * @var array<string,string[]>
     */
    private const BLOCK_BINDINGS_SUPPORTED_ATTRIBUTES = [
        'core/paragraph' => ['content'],
        'core/heading' => ['content'],
        'core/image' => ['id', 'url', 'title', 'alt'],
        'core/button' => ['url', 'text', 'linkTarget', 'rel'],
    ];

    /**
     * Attributes that WordPress registers without the source their value is
     * saved in, by block and attribute name.
     *
     * Since WordPress 7.1, `core/html` declares its `content` with no source
     * (only `"role": "local"`), while the block goes on saving it as its
     * inner HTML. Read as unsourced, the attribute was looked for in the
     * block's delimiter, where it never is, so the block came back with no
     * content at all.
     *
     * @var array<string,array<string,string>>
     */
    private const ATTRIBUTE_SOURCES_MISSING_FROM_REGISTRATION = [
        'core/html' => [
            'content' => 'raw',
        ],
    ];

    /**
     * The attributes of blocks that WordPress no longer registers, but
     * that posts may still hold, by block and attribute name.
     *
     * `core/subhead` was dropped from WordPress, and its posts keep it
     * as it was saved: the text in its `<p>`. Unregistered, its text
     * was not read at all.
     *
     * @var array<string,array<string,array<string,string>>>
     */
    private const UNREGISTERED_BLOCK_ATTRIBUTES = [
        'core/subhead' => [
            'content' => [
                'type' => 'string',
                'source' => 'html',
                'selector' => 'p',
            ],
        ],
    ];

    private bool $includeInnerContent = false;
    private bool $resolveSyncedPatterns = false;
    private bool $resolveBlockBindings = false;
    /**
     * The synced patterns being resolved, to stop a pattern
     * that (directly or not) references itself
     *
     * @var array<int,true>
     */
    private array $resolvingSyncedPatternIDs = [];

    private ?CustomPostTypeAPIInterface $customPostTypeAPI = null;

    final protected function getCustomPostTypeAPI(): CustomPostTypeAPIInterface
    {
        if ($this->customPostTypeAPI === null) {
            /** @var CustomPostTypeAPIInterface */
            $customPostTypeAPI = $this->instanceManager->getInstance(CustomPostTypeAPIInterface::class);
            $this->customPostTypeAPI = $customPostTypeAPI;
        }
        return $this->customPostTypeAPI;
    }

    /**
     * @param array<string,mixed> $options An associative array of options. Can contain keys:
     *              'filter': An associative array of options for filtering blocks. Can contain keys:
     *                      'exclude': An array of block names to block from the response.
     *                      'include': An array of block names that are allowed in the response.
     *              'include-inner-content': Indicate if to include the "innerContent" property
     *
     * @return BlockContentParserPayload|null `null` if the custom post does not exist
     * @throws BlockContentParserException If there is any error processing the content
     */
    public function parseCustomPostIntoBlockDataItems(
        WP_Post|int $customPostObjectOrID,
        array $options = [],
    ): ?BlockContentParserPayload {
        if ($customPostObjectOrID instanceof WP_Post) {
            $customPost = $customPostObjectOrID;
        } else {
            /** @var int */
            $customPostID = $customPostObjectOrID;
            /** @var WP_Post|null */
            $customPost = get_post($customPostID);
            if ($customPost === null) {
                return null;
            }
        }
        $customPostContent = (string) $this->getCustomPostTypeAPI()->getRawContent($customPost);
        // If the post has no content, don't parse it or it'll produce an error
        if (trim($customPostContent) === '') {
            return new BlockContentParserPayload(
                [],
                null
            );
        }
        $this->setParsingOptions($options);
        $parsedBlockData = $this->parse($customPostContent, $customPost->ID, $options);
        return $this->processParsedBlockData($parsedBlockData);
    }

    /**
     * @param mixed[]|WP_Error $parsedBlockData
     * @throws BlockContentParserException
     */
    protected function processParsedBlockData(array|WP_Error $parsedBlockData): BlockContentParserPayload
    {
        if ($parsedBlockData instanceof WP_Error) {
            throw new BlockContentParserException($parsedBlockData);
        }

        /** @var array<array<string,mixed>> */
        $parsedBlockDataItems = $parsedBlockData['blocks'];
        return new BlockContentParserPayload(
            $this->castBlockDataItemsToObject($parsedBlockDataItems),
            $parsedBlockData['warnings'] ?? null
        );
    }

    /**
     * Convert each of the block data items from array to
     * object, and iteratively for its inner blocks.
     *
     * @param array<array<string,mixed>> $blockDataItems
     * @return array<stdClass>
     */
    protected function castBlockDataItemsToObject(array $blockDataItems): array
    {
        return array_map(
            /**
             * @param array<string,mixed> $item
             */
            function (array $item): stdClass {
                // Convert the block to stdClass
                $item = (object) $item;

                /**
                 * Convert the block attributes to stdClass,
                 * and all inner associative arrays too
                 */
                if (isset($item->attributes)) {
                    /** @var array<string,mixed>|stdClass */
                    $blockAttributes = $item->attributes;
                    $item->attributes = (object) MethodHelpers::recursivelyConvertAssociativeArrayToStdClass((array) $blockAttributes);
                }

                // Recursively call for the block's inner blocks'
                if (isset($item->innerBlocks)) {
                    /** @var array<array<string,mixed>> */
                    $blockInnerBlockDataItems = $item->innerBlocks;
                    $item->innerBlocks = $this->castBlockDataItemsToObject($blockInnerBlockDataItems);
                }

                return $item;
            },
            $blockDataItems
        );
    }

    /**
     * @param array<string,mixed> $options An associative array of options. Can contain keys:
     *              'filter': An associative array of options for filtering blocks. Can contain keys:
     *                      'exclude': An array of block names to block from the response.
     *                      'include': An array of block names that are allowed in the response.
     *              'include-inner-content': Indicate if to include the "innerContent" property
     *              'use-html5-parser': Indicate if to use the HTML5 parser.
     *                  Default: true.
     *                  When parsing HTML5, the parser will convert non-breaking space "U+00A0" to "&nbsp;" entities,
     *                  and then the search/replace in "rawContent" will fail.
     *                  Then allow to disable the HTML5 parser.
     *
     * @throws BlockContentParserException If there is any error processing the content
     */
    public function parseCustomPostContentIntoBlockDataItems(
        string $customPostContent,
        array $options = [],
    ): BlockContentParserPayload {
        $this->setParsingOptions($options);
        $parsedBlockData = $this->parse($customPostContent, null, $options);
        return $this->processParsedBlockData($parsedBlockData);
    }

    /**
     * @param array<string,mixed> $options
     */
    protected function setParsingOptions(array $options): void
    {
        $this->includeInnerContent = $options['include-inner-content'] ?? false;
        $this->resolveSyncedPatterns = $options['resolve-synced-patterns'] ?? false;
        $this->resolveBlockBindings = $options['resolve-block-bindings'] ?? false;
    }

    /**
     * ----------------------------------------------------------------
     *
     * All code below has been copied from `ContentParser`
     * from project `Automattic/vip-block-data-api`.
     *
     * @see https://github.com/Automattic/vip-block-data-api/blob/9f0a86db300fd37555bb76843f0662bd1c4f0dfb/src/parser/content-parser.php
     *
     * ----------------------------------------------------------------
     */

    protected WP_Block_Type_Registry $block_registry;
    protected ?int $post_id;
    /** @var string[] */
    protected array $warnings = [];

    public function __construct(WP_Block_Type_Registry|null $block_registry = null)
    {
        if (null === $block_registry) {
            $block_registry = WP_Block_Type_Registry::get_instance();
        }

        $this->block_registry = $block_registry;
    }

    /**
     * @param array<string,mixed> $block
     * @param array<string,mixed> $options
     *
     * phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps
     */
    public function should_block_be_included(array $block, string $block_name, array $options): bool
    {
        /**
         * $filter_options An associative array of options for filtering blocks. Can contain keys:
         *  'exclude': An array of block names to block from the response.
         *  'include': An array of block names that are allowed in the response.
         *
         * @var array<string,mixed>
         */
        $filter_options = $options['filter'] ?? [];
        $is_block_included = true;

        if (! empty($filter_options['include'])) {
            $is_block_included = in_array($block_name, $filter_options['include']);
        } elseif (! empty($filter_options['exclude'])) {
            $is_block_included = ! in_array($block_name, $filter_options['exclude']);
        }

        /**
         * Filter out blocks from the blocks output
         *
         * @param bool   $is_block_included True if the block should be included, or false to filter it out.
         * @param string $block_name    The name of the parsed block, e.g. 'core/paragraph'.
         * @param string $block         The result of parse_blocks() for this block.
         *                              Contains 'blockName', 'attrs', 'innerHTML', and 'innerBlocks' keys.
         */
        // return apply_filters( 'vip_block_data_api__allow_block', $is_block_included, $block_name, $block );
        return $is_block_included;
    }

    /**
     * @param string $post_content HTML content of a post.
     * @param int|null $post_id ID of the post being parsed. Required for blocks containing meta-sourced attributes and some block filters.
     * @param array<string,mixed> $options An associative array of options.
     *
     * @return mixed[]|WP_Error
     */
    protected function parse(string $post_content, ?int $post_id = null, array $options = []): array|WP_Error
    {
        /**
         * $filter_options An associative array of options for filtering blocks. Can contain keys:
         *  'exclude': An array of block names to block from the response.
         *  'include': An array of block names that are allowed in the response.
         *
         * @var array<string,mixed>
         */
        $filter_options = $options['filter'] ?? [];
        if (isset($filter_options['exclude']) && isset($filter_options['include'])) {
            // return new WP_Error('vip-block-data-api-invalid-params', 'Cannot provide blocks to exclude and include at the same time', [ 'status' => 400 ]);
            return new WP_Error(
                'vip-block-data-api-invalid-params',
                __('Cannot provide blocks to exclude and include at the same time', 'gatographql'),
                [ 'status' => 400 ]
            );
        }

        $this->post_id  = $post_id;
        $this->warnings = [];

        // An empty `post_content` fails `has_blocks` check, but is still valid.
        $has_content = trim($post_content) !== '';

        if ($has_content && ! has_blocks($post_content)) {
            // $error_message = join(' ', [
            //     sprintf('Error parsing post ID %d: This post does not appear to contain block content.', $post_id),
            //     'The VIP Block Data API is designed to parse Gutenberg blocks and can not read classic editor content.',
            // ]);
            $error_message = join(' ', [
                sprintf(
                    __('Error parsing post ID %d: This post does not appear to contain block content.', 'gatographql'),
                    $post_id
                ),
                __('This fields is designed to parse Gutenberg blocks and can not read classic editor content.', 'gatographql'),
            ]);

            return new WP_Error('vip-block-data-api-no-blocks', $error_message, [ 'status' => 400 ]);
        }

        $parsing_error = false;

        try {
            $blocks = $this->parseBlocksWithoutWhitespace($post_content);

            $registered_blocks = $this->block_registry->get_all_registered();

            $context = [];
            if ($post_id !== null) {
                $context['postId'] = $post_id;
                $context['postType'] = get_post_type($post_id);
            }

            $sourced_blocks = array_map(function ($block) use ($registered_blocks, $options, $context) {
                return $this->source_block($block, $registered_blocks, $options, $context);
            }, $blocks);

            $sourced_blocks = array_values(array_filter($sourced_blocks));

            $result = [
                'blocks' => $sourced_blocks,
            ];

            if (! empty($this->warnings)) {
                $result['warnings'] = $this->warnings;
            }

            // Debug output
            if ($this->is_debug_enabled()) {
                $result['debug'] = [
                    'blocks_parsed' => $blocks,
                    'content'       => $post_content,
                ];
            }
        } catch (Throwable $error) {
            $parsing_error = $error;
        }

        if ($parsing_error) {
            $error_message = sprintf('Error parsing post ID %d: %s', $post_id, /*$parsing_error->getMessage()*/__('This post either does not contain block content, or its block content has errors. (Edit the post within the WordPress editor, fix the errors, save, and try again.)', 'gatographql'));
            return new WP_Error('vip-block-data-api-parser-error', $error_message, [
                'status'  => 500,
                'details' => $parsing_error->__toString(),
            ]);
        } else {
            return $result;
        }
    }

    /**
     * Parse the blocks, removing the whitespace between them
     * (which `parse_blocks()` returns as blocks with no name)
     *
     * @return array<array<string,mixed>>
     */
    protected function parseBlocksWithoutWhitespace(string $content): array
    {
        return array_values(array_filter(parse_blocks($content), function ($block) {
            $is_whitespace_block = ( null === $block['blockName'] && empty(trim($block['innerHTML'])) );
            return ! $is_whitespace_block;
        }));
    }

    /**
     * @param array<string,mixed> $block
     * @param WP_Block_Type[] $registered_blocks
     * @param array<string,mixed> $options
     * @param array<string,mixed> $context The context available to the block (eg: `postId`), as when rendering it
     *
     * @return array<string,mixed>|null
     *
     * @access private
     *
     * phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps
     */
    protected function source_block(array $block, array $registered_blocks, array $options = [], array $context = []): ?array
    {
        /**
         * HTML between the blocks of a post (one the editor converted only in
         * part, or written to the database directly) comes from the parser
         * with no name. Read as is, it failed the whole post, every block in
         * it included, for not being block content.
         */
        $block_name = $block['blockName'] ?? self::FREEFORM_BLOCK_NAME;
        $block['blockName'] = $block_name;

        if (! $this->should_block_be_included($block, $block_name, $options)) {
            return null;
        }

        if (! isset($registered_blocks[ $block_name ]) && ! isset(self::UNREGISTERED_BLOCK_ATTRIBUTES[ $block_name ])) {
            /** @var ModuleConfiguration */
            $moduleConfiguration = App::getModule(Module::class)->getConfiguration();
            if ($moduleConfiguration->addMissingBlockWarning()) {
                $this->add_missing_block_warning($block_name);
            }
        }

        $useHTML5Parser = $options['use-html5-parser'] ?? true;

        $block_definition            = $registered_blocks[ $block_name ] ?? null;
        $block_definition_attributes = $block_definition->attributes ?? self::UNREGISTERED_BLOCK_ATTRIBUTES[ $block_name ] ?? [];

        $block_attributes = $block['attrs'];

        foreach ($block_definition_attributes as $block_attribute_name => $block_attribute_definition) {
            if (
                !isset($block_attribute_definition['source'])
                && isset(self::ATTRIBUTE_SOURCES_MISSING_FROM_REGISTRATION[$block_name][$block_attribute_name])
            ) {
                $block_attribute_definition['source'] = self::ATTRIBUTE_SOURCES_MISSING_FROM_REGISTRATION[$block_name][$block_attribute_name];
            }

            $attribute_source        = $block_attribute_definition['source'] ?? null;
            $attribute_default_value = $block_attribute_definition['default'] ?? null;

            if (null === $attribute_source) {
                // Unsourced attributes are stored in the block's delimiter attributes, skip DOM parser

                if (isset($block_attributes[ $block_attribute_name ])) {
                    // Attribute is already set in the block's delimiter attributes, skip
                    continue;
                } elseif (null !== $attribute_default_value) {
                    // Attribute is unset and has a default value, use default value
                    $block_attributes[ $block_attribute_name ] = $attribute_default_value;
                    continue;
                } else {
                    // Attribute is unset and has no default value, skip
                    continue;
                }
            }

            // Specify a manual doctype so that the parser will use the HTML5 parser
            $crawler = new Crawler(
                sprintf('<!doctype html><html><body>%s</body></html>', $block['innerHTML']),
                null,
                null,
                // Parsing HTML5 will convert non-breaking space "U+00A0" to "&nbsp;" entities,
                // and then the search/replace in "rawContent" will fail.
                // Then allow to disable the HTML5 parser.
                $useHTML5Parser,
            );

            // Enter the <body> tag for block parsing
            $crawler = $crawler->filter('body');

            /**
             * A block rendered in PHP can keep a sourced attribute in its
             * delimiter attributes (Etch does with the `content` of
             * `etch/text`), and that is where WordPress reads it from when
             * rendering the block. When the HTML holds no value for it, the
             * delimiter's is the attribute's, not the default.
             */
            $attribute_value = $this->source_attribute_value($crawler, $block_attribute_definition);
            if (null === $attribute_value) {
                if (isset($block_attributes[ $block_attribute_name ])) {
                    continue;
                }
                $attribute_value = $attribute_default_value;
            }

            if (null !== $attribute_value) {
                $block_attributes[ $block_attribute_name ] = $attribute_value;
            }
        }

        if ($this->resolveBlockBindings) {
            $block_attributes = array_merge(
                $block_attributes,
                $this->getBlockBindingsAttributes($block, $context)
            );
        }

        // Sourced attributes already pass through the HTML5 DOM crawler above (which
        // converts the non-breaking space "U+00A0" (UTF-8 bytes "\xc2\xa0") to "&nbsp;"),
        // but unsourced attributes are taken raw from the block-delimiter JSON. Normalize
        // them here too so all string values are consistent with the HTML5-parsed form.
        if ($useHTML5Parser) {
            $block_attributes = $this->normalizeAttributeValueForHTML5Parser($block_attributes);
        }

        $sourced_block = [
            'name'          => $block_name,
            'attributes'    => $block_attributes,
        ];

        /**
         * Gato GraphQL addition
         */
        if ($this->includeInnerContent && isset($block['innerContent'])) {
            $sourced_block['innerContent'] = $block['innerContent'];
        }

        if (isset($block['innerBlocks'])) {
            $inner_blocks = array_map(function ($block) use ($registered_blocks, $options, $context) {
                return $this->source_block($block, $registered_blocks, $options, $context);
            }, $block['innerBlocks']);

            $inner_blocks = array_values(array_filter($inner_blocks));

            if (! empty($inner_blocks)) {
                $sourced_block['innerBlocks'] = $inner_blocks;
            }
        }

        if ($this->resolveSyncedPatterns && $block_name === self::SYNCED_PATTERN_BLOCK_NAME) {
            $inner_blocks = $this->getSyncedPatternInnerBlocks($block, $registered_blocks, $options, $context);
            if ($inner_blocks !== []) {
                $sourced_block['innerBlocks'] = $inner_blocks;
            }
        }

        if ($this->is_debug_enabled()) {
            $sourced_block['debug'] = [
                'block_definition_attributes' => $block_definition_attributes,
            ];
        }

        /**
         * Filters a block when parsing is complete.
         *
         * @param array<string,mixed> $sourced_block An associative array of parsed block data with keys 'name' and 'attribute'.
         * @param string $block_name The name of the parsed block, e.g. 'core/paragraph'.
         * @param string $post_id The post ID associated with the parsed block.
         * @param string $block The result of parse_blocks() for this block. Contains 'blockName', 'attrs', 'innerHTML', and 'innerBlocks' keys.
         */
        // $sourced_block = apply_filters( 'vip_block_data_api__sourced_block_result', $sourced_block, $block_name, $this->post_id, $block );

        // If attributes are empty, explicitly use an object to avoid encoding an empty array in JSON
        if (empty($sourced_block['attributes'])) {
            $sourced_block['attributes'] = (object) [];
        }

        return $sourced_block;
    }

    /**
     * The blocks of the synced pattern referenced by a `core/block`
     * block, as its inner blocks. As when WordPress renders it,
     * the pattern must be published and not password-protected,
     * and its blocks receive the overrides set in the referencing
     * block (attribute `content`) as context `pattern/overrides`.
     *
     * The pattern's blocks are parsed from its content (instead of
     * rendering the pattern), so each block appears once, under
     * its own parent.
     *
     * @param array<string,mixed> $block
     * @param WP_Block_Type[] $registered_blocks
     * @param array<string,mixed> $options
     * @param array<string,mixed> $context
     * @return array<array<string,mixed>>
     */
    protected function getSyncedPatternInnerBlocks(array $block, array $registered_blocks, array $options, array $context): array
    {
        /** @var array<string,mixed> */
        $attrs = $block['attrs'];
        $ref = $attrs['ref'] ?? null;
        if (!is_numeric($ref)) {
            return [];
        }
        $syncedPatternID = (int) $ref;
        if (isset($this->resolvingSyncedPatternIDs[$syncedPatternID])) {
            return [];
        }

        $syncedPattern = get_post($syncedPatternID);
        if (
            !($syncedPattern instanceof WP_Post)
            || $syncedPattern->post_type !== 'wp_block'
            || $syncedPattern->post_status !== 'publish'
            || $syncedPattern->post_password !== ''
        ) {
            return [];
        }

        if (isset($attrs['content'])) {
            $context['pattern/overrides'] = $attrs['content'];
        }

        $this->resolvingSyncedPatternIDs[$syncedPatternID] = true;
        try {
            $inner_blocks = array_map(
                fn (array $innerBlock) => $this->source_block($innerBlock, $registered_blocks, $options, $context),
                $this->parseBlocksWithoutWhitespace($syncedPattern->post_content)
            );
        } finally {
            unset($this->resolvingSyncedPatternIDs[$syncedPatternID]);
        }
        return array_values(array_filter($inner_blocks));
    }

    /**
     * The values of the block's attributes bound to a source (via
     * the Block Bindings API), such as a post meta, or an override
     * in a synced pattern.
     *
     * Same logic as in `WP_Block::process_block_bindings()`,
     * without rendering the block.
     *
     * @param array<string,mixed> $block
     * @param array<string,mixed> $context
     * @return array<string,mixed>
     */
    protected function getBlockBindingsAttributes(array $block, array $context): array
    {
        /** @var string */
        $block_name = $block['blockName'];
        /** @var array<string,mixed> */
        $attrs = $block['attrs'];
        $bindings = $attrs['metadata']['bindings'] ?? null;
        if (!is_array($bindings) || $bindings === []) {
            return [];
        }
        $supported_attributes = $this->getBlockBindingsSupportedAttributes($block_name);
        if ($supported_attributes === []) {
            return [];
        }

        $computed_attributes = [];

        /**
         * A default binding for pattern overrides applies
         * to all the supported attributes
         */
        if (($bindings['__default']['source'] ?? null) === 'core/pattern-overrides') {
            $updated_bindings = [];
            foreach ($supported_attributes as $attribute_name) {
                $updated_bindings[$attribute_name] = $bindings[$attribute_name] ?? ['source' => 'core/pattern-overrides'];
            }
            $bindings = $updated_bindings;
            /** @var array<string,mixed> */
            $metadata = $attrs['metadata'];
            $computed_attributes['metadata'] = array_merge(
                $metadata,
                ['bindings' => $bindings]
            );
        }

        $block_instance = new WP_Block($block, $context, $this->block_registry);
        foreach ($bindings as $attribute_name => $block_binding) {
            if (
                !in_array($attribute_name, $supported_attributes, true)
                || !is_array($block_binding)
                || !is_string($block_binding['source'] ?? null)
            ) {
                continue;
            }
            $block_binding_source = get_block_bindings_source($block_binding['source']);
            if ($block_binding_source === null) {
                continue;
            }
            /**
             * Property `uses_context` was added in WordPress 6.7
             *
             * @var string[]
             */
            $uses_context = get_object_vars($block_binding_source)['uses_context'] ?? [];
            foreach ($uses_context as $context_name) {
                if (array_key_exists($context_name, $context)) {
                    $block_instance->context[$context_name] = $context[$context_name];
                }
            }
            /** @var array<string,mixed> */
            $source_args = !empty($block_binding['args']) && is_array($block_binding['args']) ? $block_binding['args'] : [];
            $source_value = $block_binding_source->get_value($source_args, $block_instance, $attribute_name);
            if ($source_value !== null) {
                $computed_attributes[$attribute_name] = $source_value;
            }
        }
        return $computed_attributes;
    }

    /**
     * @return string[]
     */
    protected function getBlockBindingsSupportedAttributes(string $block_name): array
    {
        if (function_exists('get_block_bindings_supported_attributes')) {
            return get_block_bindings_supported_attributes($block_name);
        }
        return self::BLOCK_BINDINGS_SUPPORTED_ATTRIBUTES[$block_name] ?? [];
    }

    /**
     * Recursively replace the non-breaking space "U+00A0" (UTF-8 bytes "\xc2\xa0") with
     * "&nbsp;" in every string value of an attribute payload (string, list, or stdClass),
     * to mirror what the HTML5 DOM parser produces for sourced attributes.
     */
    protected function normalizeAttributeValueForHTML5Parser(mixed $value): mixed
    {
        if (is_string($value)) {
            return str_replace("\xc2\xa0", '&nbsp;', $value);
        }
        if (is_array($value)) {
            return array_map($this->normalizeAttributeValueForHTML5Parser(...), $value);
        }
        if ($value instanceof stdClass) {
            $clone = clone $value;
            foreach (get_object_vars($clone) as $key => $val) {
                $clone->$key = $this->normalizeAttributeValueForHTML5Parser($val);
            }
            return $clone;
        }
        return $value;
    }

    /**
     * @param array<string,mixed> $block_attribute_definition
     *
     * @return mixed The sourced value, or else the attribute's default, which can be of any type
     *
     * @access private
     *
     * phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps
     */
    protected function source_attribute(Crawler $crawler, array $block_attribute_definition): mixed
    {
        $attribute_value = $this->source_attribute_value($crawler, $block_attribute_definition);

        if (null === $attribute_value) {
            $attribute_value = $block_attribute_definition['default'] ?? null;
        }

        return $attribute_value;
    }

    /**
     * @param array<string,mixed> $block_attribute_definition
     *
     * @return mixed The sourced value, or null when the HTML holds none
     *
     * @access private
     *
     * phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps
     */
    protected function source_attribute_value(Crawler $crawler, array $block_attribute_definition): mixed
    {
        $attribute_value  = null;
        $attribute_source = $block_attribute_definition['source'];

        // See block attribute sources:
        // https://developer.wordpress.org/block-editor/reference-guides/block-api/block-attributes/#value-source
        if ('attribute' === $attribute_source || 'property' === $attribute_source) {
            // 'property' sources were removed in 2018. Default to attribute value.
            // https://github.com/WordPress/gutenberg/pull/8276

            $attribute_value = $this->source_block_attribute($crawler, $block_attribute_definition);
        } elseif ('rich-text' === $attribute_source) {
            // Most 'html' sources were converted to 'rich-text' in WordPress 6.5.
            // https://github.com/WordPress/gutenberg/pull/43204

            $attribute_value = $this->source_block_rich_text($crawler, $block_attribute_definition);
        } elseif ('html' === $attribute_source) {
            $attribute_value = $this->source_block_html($crawler, $block_attribute_definition);
        } elseif ('text' === $attribute_source) {
            $attribute_value = $this->source_block_text($crawler, $block_attribute_definition);
        } elseif ('tag' === $attribute_source) {
            $attribute_value = $this->source_block_tag($crawler, $block_attribute_definition);
        } elseif ('raw' === $attribute_source) {
            $attribute_value = $this->source_block_raw($crawler, $block_attribute_definition);
        } elseif ('query' === $attribute_source) {
            $attribute_value = $this->source_block_query($crawler, $block_attribute_definition);
        } elseif ('meta' === $attribute_source) {
            $attribute_value = $this->source_block_meta($block_attribute_definition);
        } elseif ('node' === $attribute_source) {
            $attribute_value = $this->source_block_node($crawler, $block_attribute_definition);
        } elseif ('children' === $attribute_source) {
            $attribute_value = $this->source_block_children($crawler, $block_attribute_definition);
        }

        return $attribute_value;
    }

    /**
     * Select the elements matching the selector within the node,
     * as `querySelectorAll` does in the editor, so the node itself
     * is never a match.
     *
     * `Crawler::filter()` also matches the node itself, so selector
     * `*` (as used by the `anchor` block support) matched the `<body>`
     * wrapping the block, which has no attributes, and the attribute
     * came back empty.
     *
     * @see https://github.com/Automattic/vip-block-data-api/pull/71
     *
     * phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps
     */
    protected function filter_by_selector(Crawler $crawler, string $selector): Crawler
    {
        return $crawler->children()->filter($selector);
    }

    /**
     * @param array<string,mixed> $block_attribute_definition
     *
     *
     * @access private
     *
     * phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps
     */
    protected function source_block_attribute(Crawler $crawler, array $block_attribute_definition): string|bool|null
    {
        // 'attribute' sources:
        // https://developer.wordpress.org/block-editor/reference-guides/block-api/block-attributes/#attribute-source

        $attribute_value = null;
        $attribute       = $block_attribute_definition['attribute'];
        $selector        = $block_attribute_definition['selector'] ?? null;

        if (null !== $selector) {
            $crawler = $this->filter_by_selector($crawler, $selector);
        }

        if ($crawler->count() > 0) {
            $attribute_value = $crawler->attr($attribute);
            if ('boolean' === ($block_attribute_definition['type'] ?? null)) {
                // HTML boolean attributes are true when present, even if written as
                // controls="false". Omit the attribute to mean false; preserve that false
                // instead of replacing it with the block's default.
                $attribute_value = null !== $attribute_value;
            }
        }

        return $attribute_value;
    }

    /**
     * @param array<string,mixed> $block_attribute_definition
     *
     *
     * @access private
     *
     * phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps
     */
    protected function source_block_html(Crawler $crawler, array $block_attribute_definition): ?string
    {
        // 'html' sources:
        // https://developer.wordpress.org/block-editor/reference-guides/block-api/block-attributes/#html-source

        $attribute_value = null;
        $selector        = $block_attribute_definition['selector'] ?? null;

        if (null !== $selector) {
            $crawler = $this->filter_by_selector($crawler, $selector);
        }

        if ($crawler->count() > 0) {
            $multiline_selector = $block_attribute_definition['multiline'] ?? null;

            if (null === $multiline_selector) {
                $attribute_value = $crawler->html();
            } else {
                $multiline_parts = $crawler->filter($multiline_selector)->each(function ($node) {
                    return $node->outerHtml();
                });

                $attribute_value = join('', $multiline_parts);
            }
        }

        return $attribute_value;
    }

    /**
     * Helper function to process the `rich-text` source attribute.
     * At present, the main difference from `html` is that `rich-text` does not support multiline selectors.
     *
     * @param Crawler $crawler Crawler instance.
     * @param array<string,mixed> $block_attribute_definition Definition of the block attribute.
     *
     *
     * @access private
     *
     * phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps
     */
    protected function source_block_rich_text(Crawler $crawler, array $block_attribute_definition): ?string
    {
        // 'rich-text' sources:
        // https://github.com/WordPress/gutenberg/blob/6a42225124e69276a2deec4597a855bb504b37cc/packages/blocks/src/api/parser/get-block-attributes.js#L228-L232

        $attribute_value = null;
        $selector        = $block_attribute_definition['selector'] ?? null;

        if (null !== $selector) {
            $crawler = $this->filter_by_selector($crawler, $selector);
        }

        if ($crawler->count() > 0) {
            $attribute_value = $crawler->html();
        }

        return $attribute_value;
    }

    /**
     * @param array<string,mixed> $block_attribute_definition
     *
     *
     * @access private
     *
     * phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps
     */
    protected function source_block_text(Crawler $crawler, array $block_attribute_definition): ?string
    {
        // 'text' sources:
        // https://developer.wordpress.org/block-editor/reference-guides/block-api/block-attributes/#text-source

        $attribute_value = null;
        $selector        = $block_attribute_definition['selector'] ?? null;

        if (null !== $selector) {
            $crawler = $this->filter_by_selector($crawler, $selector);
        }

        if ($crawler->count() > 0) {
            $attribute_value = $crawler->text();
        }

        return $attribute_value;
    }

    /**
     * @param array<string,mixed> $block_attribute_definition
     *
     * @return mixed[]|null
     *
     * @access private
     *
     * phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps
     */
    protected function source_block_query(Crawler $crawler, array $block_attribute_definition): ?array
    {
        // 'query' sources:
        // https://developer.wordpress.org/block-editor/reference-guides/block-api/block-attributes/#query-source

        $query_items = $block_attribute_definition['query'];
        $selector    = $block_attribute_definition['selector'] ?? null;

        if (null !== $selector) {
            $crawler = $this->filter_by_selector($crawler, $selector);
        }

        $attribute_values = $crawler->each(function ($node) use ($query_items) {
            $attribute_value = array_map(function ($query_item) use ($node) {
                return $this->source_attribute($node, $query_item);
            }, $query_items);

            // Remove unsourced query values
            $attribute_value = array_filter($attribute_value, function ($value) {
                return null !== $value;
            });

            return $attribute_value;
        });


        return $attribute_values;
    }

    /**
     * @param array<string,mixed> $block_attribute_definition
     *
     *
     * @access private
     *
     * phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps
     */
    protected function source_block_tag(Crawler $crawler, array $block_attribute_definition): ?string
    {
        // The only current usage of the 'tag' attribute is Gutenberg core is the 'core/table' block:
        // https://github.com/WordPress/gutenberg/blob/796b800/packages/block-library/src/table/block.json#L39
        // Also see tag attribute parsing in Gutenberg:
        // https://github.com/WordPress/gutenberg/blob/6517008/packages/blocks/src/api/parser/get-block-attributes.js#L225

        $attribute_value = null;
        $selector        = $block_attribute_definition['selector'] ?? null;

        if (null !== $selector) {
            $crawler = $this->filter_by_selector($crawler, $selector);
        }

        if ($crawler->count() > 0) {
            $attribute_value = strtolower($crawler->nodeName());
        }

        return $attribute_value;
    }

    /**
     * @param array<string,mixed> $block_attribute_definition
     *
     *
     * @access private
     *
     * phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps
     */
    protected function source_block_raw(Crawler $crawler, array $block_attribute_definition): ?string
    {
        // The only current usage of the 'raw' attribute in Gutenberg core is the 'core/html' block:
        // https://github.com/WordPress/gutenberg/blob/6517008/packages/block-library/src/html/block.json#L13
        // Also see tag attribute parsing in Gutenberg:
        // https://github.com/WordPress/gutenberg/blob/6517008/packages/blocks/src/api/parser/get-block-attributes.js#L131

        $attribute_value = null;

        if ($crawler->count() > 0) {
            $attribute_value = trim($crawler->outerHtml());
            // $crawler's outerHtml() will only return the HTML of the first node in this raw HTML.
            // If the raw HTML contains multiple top-level nodes, we need to use the inner HTML of the wrapping
            // 'body' tag. This will also preserve internal whitespace in the HTML.
            $body_node = $crawler->closest('body');

            if ($body_node && $body_node->count() > 0) {
                $attribute_value = trim($body_node->html());
            }
        }

        return $attribute_value;
    }

    /**
     * @param array<string,mixed> $block_attribute_definition
     *
     *
     * @access private
     *
     * phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps
     */
    protected function source_block_meta(array $block_attribute_definition): ?string
    {
        // 'meta' sources:
        // https://developer.wordpress.org/block-editor/reference-guides/block-api/block-attributes/#meta-source

        $post = get_post($this->post_id);
        if (null === $post) {
            return null;
        }

        $meta_key            = $block_attribute_definition['meta'];
        $is_metadata_present = metadata_exists('post', $post->ID, $meta_key);

        if (! $is_metadata_present) {
            return null;
        } else {
            return get_post_meta($post->ID, $meta_key, true);
        }
    }

    /**
     * @param array<string,mixed> $block_attribute_definition
     *
     * @return mixed[]|null
     *
     * @access private
     *
     * phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps
     */
    protected function source_block_children(Crawler $crawler, array $block_attribute_definition): ?array
    {
        // 'children' attribute usage was removed from core in 2018, but not officially deprecated until WordPress 6.1:
        // https://github.com/WordPress/gutenberg/pull/44265
        // Parsing code for 'children' sources can be found here:
        // https://github.com/WordPress/gutenberg/blob/dd0504b/packages/blocks/src/api/children.js#L149

        $attribute_values = [];
        $selector         = $block_attribute_definition['selector'] ?? null;

        if (null !== $selector) {
            $crawler = $this->filter_by_selector($crawler, $selector);
        }

        if ($crawler->count() === 0) {
            // If the selector doesn't exist, return a default empty array
            return $attribute_values;
        }

        $children = $crawler->children();

        if ($children->count() === 0) {
            // 'children' attributes can be a single element. In this case, return the element value in an array.
            $attribute_values = [
                $crawler->getNode(0)->nodeValue,
            ];
        } else {
            // Use DOMDocument childNodes directly to preserve text nodes. $crawler->children() will return only
            // element nodes and omit text content.
            $children_nodes = $crawler->getNode(0)->childNodes;

            foreach ($children_nodes as $node) {
                $node_value = $this->from_dom_node($node);

                if ($node_value) {
                    $attribute_values[] = $node_value;
                }
            }
        }

        return $attribute_values;
    }

    /**
     * @param array<string,mixed> $block_attribute_definition
     *
     * @return mixed[]|string|null
     *
     * @access private
     *
     * phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps
     */
    protected function source_block_node(Crawler $crawler, array $block_attribute_definition): array|string|null
    {
        // 'node' attribute usage was removed from core in 2018, but not officially deprecated until WordPress 6.1:
        // https://github.com/WordPress/gutenberg/pull/44265
        // Parsing code for 'node' sources can be found here:
        // https://github.com/WordPress/gutenberg/blob/dd0504bd34c29b5b2824d82c8d2bb3a8d0f071ec/packages/blocks/src/api/node.js#L125

        $attribute_value = null;
        $selector        = $block_attribute_definition['selector'] ?? null;

        if (null !== $selector) {
            $crawler = $this->filter_by_selector($crawler, $selector);
        }

        $node       = $crawler->getNode(0);
        $node_value = null;

        if ($node) {
            $node_value = $this->from_dom_node($node);
        }

        if (null !== $node_value) {
            $attribute_value = $node_value;
        }

        return $attribute_value;
    }

    /**
     * Helper function to process markup used by the deprecated 'node' and 'children' sources.
     * These sources can return a representation of the DOM tree and bypass the $crawler to access DOMNodes directly.
     *
     * @return mixed[]|string|null
     *
     * @access private
     *
     * phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps
     */
    protected function from_dom_node(DOMNode $node): array|string|null
    {
        // phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- external API calls

        if (XML_TEXT_NODE === $node->nodeType) {
            // For plain text nodes, return the text directly
            $text = trim($node->nodeValue);

            // Exclude whitespace-only nodes
            if (! empty($text)) {
                return $text;
            }
        } elseif (XML_ELEMENT_NODE === $node->nodeType) {
            $children = array_map([ $this, 'from_dom_node' ], iterator_to_array($node->childNodes));

            // For element nodes, recurse and return an array of child nodes
            return [
                'type'     => $node->nodeName,
                'children' => array_filter($children),
            ];
        } else {
            return null;
        }

        return null;

        // phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
    }

    /**
     * phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps
     */
    protected function add_missing_block_warning(string $block_name): void
    {
        $warning_message = sprintf('Block type "%s" is not server-side registered. Sourced block attributes will not be available.', $block_name);

        if (! in_array($warning_message, $this->warnings)) {
            $this->warnings[] = $warning_message;
        }
    }

    /**
     * phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps
     */
    protected function is_debug_enabled(): bool
    {
        // return defined( 'VIP_BLOCK_DATA_API__PARSE_DEBUG' ) && constant( 'VIP_BLOCK_DATA_API__PARSE_DEBUG' ) === true;
        return false;
    }
}
