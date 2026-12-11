<?php
declare(strict_types=1);
// This is a preview check, never an authorisation to place or release an order.
function shop_credit_preview(?array $account,array $cart): string {
    if(!sa_credit($account)){
        if(sp_allowed($account)&&($account['payment_arrangement']??null)==='account'&&!empty($account['credit_on_hold']))return 'hold';
        if(sp_allowed($account)&&($account['payment_arrangement']??null)==='deposit')return 'deposit_enquiry';
        return 'prepaid';
    }
    $limit=shop_cart_price_cents($account['credit_limit']??null);
    if(!$limit)return 'prepaid';
    if(empty($cart['items_ready']))return 'review_items';
    if($cart['total']>$limit)return 'over_limit';
    return 'balance_required';
}
function shop_credit_message(string $status): string {
    return match($status){
        'hold'=>'Account purchasing is currently unavailable. Payment with order when checkout opens.',
        'deposit_enquiry'=>'Contact CGS to arrange any agreed deposit and balance payments. Online checkout is not open yet.',
        'review_items'=>'Approved account terms — review the items in your cart first.',
        'over_limit'=>'Your cart subtotal including GST exceeds your approved credit limit. Contact CGS or pay with order when checkout opens.',
        'balance_required'=>'Approved account terms — available credit, delivery charges and final order total must be checked before account purchasing can be authorised.',
        default=>'Payment with order (checkout coming soon).'
    };
}
