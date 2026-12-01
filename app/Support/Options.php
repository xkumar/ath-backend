<?php

namespace App\Support;

/** Lists of allowed values. Kept in code (not the database) so a new value needs no migration. */
class Options
{
    public const INCLUSION_ICONS = ['accommodation' => 'Accommodation (bed)', 'meals' => 'Meals & drinking water', 'transport' => 'Transport & flight', 'guide' => 'Guide and staff', 'permits' => 'Permits', 'benefits' => 'Benefits and takeaways', 'admin' => 'Administrative & taxes'];
    public const TRIP_STATUS = ['draft' => 'Draft', 'published' => 'Published'];   // (Trashed is the trash: Move to trash / Restore)
    public const PROVIDER = ['wetravel' => 'WeTravel', 'hbl' => 'HBL (native booking)'];
    public const DEPARTURE_STATUS = ['available' => 'Available', 'guaranteed' => 'Guaranteed', 'selling_fast' => 'Selling fast', 'limited' => 'Limited', 'sold_out' => 'Sold out'];
    public const DEPARTURE_KIND = ['group' => 'Group', 'private' => 'Private'];
    public const BOOKING_STATUS = ['pending' => 'Pending', 'deposit_paid' => 'Deposit paid', 'balance_paid' => 'Confirmed (balance paid)', 'cancelled' => 'Cancelled', 'refunded' => 'Refunded'];
    public const PAYMENT_KIND = ['deposit' => 'Deposit', 'balance' => 'Balance', 'pay_page' => 'Payment page'];
    public const PAYMENT_STATUS = ['initiated' => 'Started', 'authorised' => 'Authorised', 'captured' => 'Paid', 'failed' => 'Failed', 'refunded' => 'Refunded'];
}
