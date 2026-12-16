<?php

namespace App\Enums;

enum SenderType: string
{
    case SystemOutreach = 'system_outreach';
    case SystemFollowup = 'system_followup';
    case AiAgent = 'ai_agent';
    case HumanAgent = 'human_agent';
    case Lead = 'lead';
}
