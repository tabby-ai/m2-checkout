<?php
namespace Tabby\Checkout\Setup\DB;

use Magento\Framework\DB\DataConverter\DataConverterInterface;

class DescriptionTypeDataConverter implements DataConverterInterface
{
    public function convert($value) : string
    {
        //if (!in_array($value, [1,3])) $value = 1;

        //return $value;
        return '1';
    }
}
