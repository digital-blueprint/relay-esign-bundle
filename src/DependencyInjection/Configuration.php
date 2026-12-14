<?php

declare(strict_types=1);

namespace Dbp\Relay\EsignBundle\DependencyInjection;

use Dbp\Relay\CoreBundle\Authorization\AuthorizationConfigDefinition;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\BooleanNodeDefinition;
use Symfony\Component\Config\Definition\Builder\NodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

class Configuration implements ConfigurationInterface
{
    public const ROLE_SIGNER = 'ROLE_SIGNER';
    public const ROLE_VERIFIER = 'ROLE_VERIFIER';
    public const ROLE_PROFILE_SIGNER = 'ROLE_PROFILE_SIGNER';

    private function getUserTextNode(): ArrayNodeDefinition
    {
        $builder = new ArrayNodeDefinition('user_text');
        $builder
            ->info('For extending the PDF-AS signature layout with user provided text (optional)')
            ->children()
                ->scalarNode('target_table')
                    ->info('The profile table ID to attach the content to.')
                    ->example('usercontent')
                    ->isRequired()
                ->end()
                ->integerNode('target_row')
                    ->info('The index of the first unset row in the table (starts with 1)')
                    ->example('1')
                    ->isRequired()
                ->end()
                ->booleanNode('separator')
                    ->info('Indicates whether user and system text should be visibly separated by a separator or not')
                    ->example('true')
                    ->defaultFalse()
                ->end()
                ->arrayNode('attach')
                    ->info('In case there is content "child_table" will be attached to "parent_table" at "parent_row" (optional)')
                    ->children()
                        ->scalarNode('parent_table')
                            ->info('The name of the parent table')
                            ->example('parent')
                            ->isRequired()
                        ->end()
                        ->scalarNode('child_table')
                            ->info('Child table name')
                            ->example('child')
                            ->isRequired()
                        ->end()
                        ->integerNode('parent_row')
                            ->info('The index of the row where the child table will be attached to')
                            ->example('4')
                            ->isRequired()
                        ->end()
                    ->end()
                ->end()
            ->end();

        return $builder;
    }

    private function getSystemTextNode(): ArrayNodeDefinition
    {
        $builder = new ArrayNodeDefinition('system_text');
        $builder
            ->info('For extending the PDF-AS signature layout with system provided text (optional)')
                ->children()
                ->scalarNode('target_table')
                    ->info('The profile table ID to attach the content to.')
                    ->example('systemcontent')
                    ->isRequired()
                ->end()
                ->scalarNode('name_table')
                    ->info('The profile table ID in which the name should be written. Only needed if the styling of the name should be different from the other system content.')
                    ->example('name')
                ->end()
                ->integerNode('target_row')
                    ->info('The index of the first unset row in the table (starts with 1)')
                    ->example('1')
                    ->isRequired()
                ->end()
                ->arrayNode('attach')
                    ->info('In case there is content "child_table" will be attached to "parent_table" at "parent_row" (optional)')
                    ->children()
                        ->scalarNode('parent_table')
                            ->info('The name of the parent table')
                            ->example('parent')
                            ->isRequired()
                        ->end()
                        ->scalarNode('child_table')
                            ->info('Child table name')
                            ->example('child')
                            ->isRequired()
                        ->end()
                        ->integerNode('parent_row')
                            ->info('The index of the row where the child table will be attached to')
                            ->example('4')
                            ->isRequired()
                        ->end()
                    ->end()
                ->end()
            ->end();

        return $builder;
    }

    private function getHideFromListingNode(): BooleanNodeDefinition
    {
        return (new BooleanNodeDefinition('hide_from_listing'))
            ->info('Whether to omit the profile from the profiles API without changing signing or preview permissions')
            ->defaultFalse();
    }

    private function getAuthNode(): NodeDefinition
    {
        return AuthorizationConfigDefinition::create()
            ->addRole(self::ROLE_SIGNER, 'user.isAuthenticated()', 'Returns true if the user is allowed to sign things in general.')
            ->addRole(self::ROLE_VERIFIER, 'false', 'Returns true if the user is allowed to verify signatures.')
            ->addResourcePermission(self::ROLE_PROFILE_SIGNER, 'false', 'Returns true if the user can sign with the given profile.')
            ->getNodeDefinition();
    }

    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('dbp_relay_esign');

        $treeBuilder->getRootNode()
            ->children()
                ->arrayNode('qualified_signature')
                    ->children()
                        ->scalarNode('server_url')
                            ->info('The URL to the PDF-AS server for qualified signatures')
                            ->example('https://pdfas.example.com/pdf-as-web')
                            ->isRequired()
                        ->end()
                        ->arrayNode('profiles')
                            ->arrayPrototype()
                                ->children()
                                    ->scalarNode('name')
                                        ->info('The name of the profile, this needs to be passed to the API')
                                        ->example('myprofile')
                                        ->isRequired()
                                    ->end()
                                    ->scalarNode('role')
                                        ->info('The Symfony role required to use this profile. If set, overrides the authorization config.')
                                        ->example('ROLE_FOOBAR')
                                        ->setDeprecated('dbp/relay-esign-bundle', '???', 'The "%node%" option is deprecated. Use the global authorization node instead.')
                                    ->end()
                                    ->scalarNode('profile_id')
                                        ->info('The PDF-AS signature profile ID to use')
                                        ->example('MYPROFILE')
                                        ->isRequired()
                                    ->end()
                                    ->scalarNode('allow_annotations')
                                        ->info('Indicates whether the user is allowed to add annotations to a PDF with this profile')
                                        ->example('true')
                                        ->isRequired()
                                    ->end()
                                    ->scalarNode('allow_manual_positioning')
                                        ->info('Indicates whether the user is allowed to manually position the signature mark in a PDF with this profile')
                                        ->example('true')
                                        ->isRequired()
                                    ->end()
                                    ->scalarNode('max_annotation_length')
                                        ->info('Maximum number of characters allowed per annotation field')
                                        ->example('70')
                                    ->end()
                                    ->scalarNode('language')
                                        ->info('Language (code) of the signature text')
                                        ->example('de')
                                        ->isRequired()
                                    ->end()
                                    ->booleanNode('invisible')
                                        ->info('Whether the signature is invisible or not')
                                        ->example('true')
                                        ->defaultFalse()
                                    ->end()
                                    ->append($this->getHideFromListingNode())
                                    ->append($this->getUserTextNode())
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('advanced_signature')
                    ->children()
                        ->scalarNode('server_url')
                            ->info('The URL to the PDF-AS server for advanced signatures')
                            ->example('https://pdfas.example.com/pdf-as-web')
                            ->isRequired()
                        ->end()
                        ->arrayNode('profiles')
                            ->arrayPrototype()
                                ->children()
                                    ->scalarNode('name')
                                        ->info('The name of the profile, this needs to be passed to the API')
                                        ->example('myprofile')
                                        ->isRequired()
                                    ->end()
                                    ->scalarNode('role')
                                        ->info('The Symfony role required to use this profile. If set, overrides the authorization config.')
                                        ->example('ROLE_FOOBAR')
                                        ->setDeprecated('dbp/relay-esign-bundle', '???', 'The "%node%" option is deprecated. Use the global authorization node instead.')
                                    ->end()
                                    ->scalarNode('key_id')
                                        ->info('The PDF-AS signature key ID used for singing')
                                        ->example('MYKEY')
                                        ->isRequired()
                                    ->end()
                                    ->scalarNode('profile_id')
                                        ->info('The PDF-AS signature profile ID to use')
                                        ->example('MYPROFILE')
                                        ->isRequired()
                                    ->end()
                                    ->scalarNode('allow_annotations')
                                        ->info('Indicates whether the user is allowed to add annotations to a PDF with this profile')
                                        ->example('true')
                                        ->isRequired()
                                    ->end()
                                    ->scalarNode('allow_manual_positioning')
                                        ->info('Indicates whether the user is allowed to manually position the signature mark in a PDF with this profile')
                                        ->example('true')
                                        ->isRequired()
                                    ->end()
                                    ->scalarNode('max_annotation_length')
                                        ->info('Maximum number of characters allowed per annotation field')
                                        ->example('70')
                                    ->end()
                                    ->scalarNode('language')
                                        ->info('Language (code) of the signature text')
                                        ->example('de')
                                        ->isRequired()
                                    ->end()
                                    ->booleanNode('invisible')
                                        ->info('Whether the signature is invisible or not')
                                        ->example('true')
                                        ->defaultFalse()
                                    ->end()
                                    ->booleanNode('include_username')
                                        ->info('Whether the signature should include the username of the signer or not')
                                        ->example('true')
                                        ->defaultFalse()
                                    ->end()
                                    ->booleanNode('title_inline')
                                        ->info('Whether the title of the signer should be in a separate line or not')
                                        ->example('true')
                                        ->defaultFalse()
                                    ->end()
                                    ->append($this->getHideFromListingNode())
                                    ->append($this->getSystemTextNode())
                                    ->append($this->getUserTextNode())
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->append($this->getAuthNode())
            ->end()
        ;

        return $treeBuilder;
    }
}
