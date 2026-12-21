<?php

namespace App\Support;

use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class PrintDelivery
{
    public const FIELDS = ['name', 'phone', 'line1', 'line2', 'city', 'state', 'postal_code', 'country'];

    public static function validate(Request $request, Plan $plan): array
    {
        if (!$plan->print_enabled) {
            return [];
        }

        return self::address($request->input('delivery_address'), true);
    }

    public static function address($address, bool $usOnly = false): array
    {
        $rules = ['delivery_address' => ['required', 'array']];
        foreach (self::FIELDS as $field) {
            $rules['delivery_address.'.$field] = [$field === 'line2' ? 'nullable' : 'required', 'string', 'max:200'];
        }
        $rules['delivery_address.email'] = ['nullable', 'email', 'max:200'];
        if ($usOnly) {
            $rules['delivery_address.country'][] = 'in:US';
            $rules['delivery_address.state'][] = 'in:AL,AK,AZ,AR,CA,CO,CT,DE,FL,GA,HI,ID,IL,IN,IA,KS,KY,LA,ME,MD,MA,MI,MN,MS,MO,MT,NE,NV,NH,NJ,NM,NY,NC,ND,OH,OK,OR,PA,RI,SC,SD,TN,TX,UT,VT,VA,WA,WV,WI,WY,DC';
            $rules['delivery_address.postal_code'][] = 'regex:/^\d{5}(-\d{4})?$/';
        }
        $data = Validator::make(['delivery_address' => $address], $rules)->validate();

        return array_intersect_key($data['delivery_address'], array_flip([...self::FIELDS, 'email']));
    }

    public static function metadata(Request $request, Plan $plan): array
    {
        $metadata = [
            'metadata[format_prices]' => json_encode($plan->prices()),
            'metadata[support_amount]' => (string) ($plan->selected_support_amount ?? 0),
            'metadata[print_enabled]' => $plan->print_enabled ? '1' : '0',
            'metadata[delivery_type]' => $plan->selected_delivery_type ?? ($plan->print_enabled ? 'both' : 'digital'),
        ];
        foreach (self::validate($request, $plan) as $field => $value) {
            $metadata['metadata[delivery_'.$field.']'] = $value ?? '';
        }
        return $metadata;
    }

    public static function fromMetadata(array $metadata): array
    {
        if (($metadata['print_enabled'] ?? '0') !== '1') {
            return [];
        }
        $address = [];
        foreach (self::FIELDS as $field) {
            $address[$field] = $metadata['delivery_'.$field] ?? null;
        }
        if (isset($metadata['delivery_email'])) $address['email'] = $metadata['delivery_email'];
        return self::address($address);
    }
}
