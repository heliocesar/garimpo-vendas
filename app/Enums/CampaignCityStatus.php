<?php

namespace App\Enums;

enum CampaignCityStatus: string
{
    case Pending = 'pending';
    case Scraping = 'scraping';
    case Completed = 'completed';
}
