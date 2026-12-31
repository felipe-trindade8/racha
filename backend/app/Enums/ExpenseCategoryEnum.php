<?php

namespace App\Enums;

enum ExpenseCategoryEnum: string
{
    case FieldRental = 'field_rental';
    case Meat = 'meat';
    case Drinks = 'drinks';
    case Charcoal = 'charcoal';
    case Bread = 'bread';
    case Sauces = 'sauces';
    case Disposables = 'disposables';
    case Other = 'other';
}
