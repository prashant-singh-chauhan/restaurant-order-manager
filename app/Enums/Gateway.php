<?php

namespace App\Enums;

enum Gateway: string
{
    case Razorpay = 'razorpay';
    case Stripe = 'stripe';
}
