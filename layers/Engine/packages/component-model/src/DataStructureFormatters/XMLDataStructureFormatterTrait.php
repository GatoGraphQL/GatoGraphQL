<?php

declare(strict_types=1);

namespace PoP\ComponentModel\DataStructureFormatters;

use SimpleXMLElement;

use function is_numeric;
use function is_array;
use function htmlspecialchars;

trait XMLDataStructureFormatterTrait
{
    public function getContentType(): string
    {
        return 'text/xml';
    }

    /**
     * Iterate the array and print all the entries as a properties file
     * @param array<string,mixed> $data
     */
    public function getOutputContent(array &$data): string
    {
        // Code taken from Function taken from https://stackoverflow.com/a/5965940
        $xml_data = new SimpleXMLElement('<?xml version="1.0"?><data></data>');
        $this->arrayToXML($data, $xml_data);
        $xml = $xml_data->asXML();
        if ($xml === false) {
            return '';
        }
        return $xml;
    }

    /**
     * Fill an xml element with the contents from the array
     * Taken from https://stackoverflow.com/a/5965940
     * @param array<string,mixed> $data
     */
    protected function arrayToXML(array $data, SimpleXMLElement &$xml_data): void
    {
        foreach ($data as $key => $value) {
            if (is_numeric($key)) {
                $key = 'item' . $key; //dealing with <0/>..<n/> issues
            }
            if (is_array($value)) {
                $subnode = $xml_data->addChild($key);
                $this->arrayToXML($value, $subnode);
            } else {
                $xml_data->addChild("$key", htmlspecialchars("$value"));
            }
        }
    }
}
