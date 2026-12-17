<?php

declare(strict_types=1);

namespace App\Api;

use ApiPlatform\OpenApi\Model\PathItem;
use ApiPlatform\OpenApi\OpenApi;
use Sylius\Bundle\ApiBundle\OpenApi\Documentation\DocumentationModifierInterface;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

use function in_array;

/** Remove legacy path labels emitted as invalid "ref" fields by the installed plugins. */
#[AutoconfigureTag('sylius.open_api.modifier', ['priority' => -1000])]
final class PluginDocumentation implements DocumentationModifierInterface
{
    public function modify(OpenApi $docs): OpenApi
    {
        $paths = $docs->getPaths();
        foreach ($paths->getPaths() as $path => $item) {
            if (!in_array($item->getRef(), ['MollieMethods', 'MolliePaymentStatus', 'Statistics'], true)) {
                continue;
            }

            // PathItem::withRef cannot clear a label. Keep the actual operations untouched.
            $replacement = new PathItem(
                summary: $item->getSummary(),
                description: $item->getDescription(),
                get: $item->getGet(),
                put: $item->getPut(),
                post: $item->getPost(),
                delete: $item->getDelete(),
                options: $item->getOptions(),
                head: $item->getHead(),
                patch: $item->getPatch(),
                trace: $item->getTrace(),
                servers: $item->getServers(),
                parameters: $item->getParameters(),
                query: $item->getQuery(),
                additionalOperations: $item->getAdditionalOperations(),
            );
            foreach ($item->getExtensionProperties() as $name => $value) {
                $replacement = $replacement->withExtensionProperty($name, $value);
            }
            $paths->addPath($path, $replacement);
        }

        return $docs;
    }
}
