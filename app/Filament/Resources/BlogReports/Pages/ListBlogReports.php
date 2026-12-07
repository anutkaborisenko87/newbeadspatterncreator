<?php

namespace App\Filament\Resources\BlogReports\Pages;

use App\Filament\Resources\BlogReports\BlogReportResource;
use Filament\Resources\Pages\ListRecords;

class ListBlogReports extends ListRecords
{
    protected static string $resource = BlogReportResource::class;
}
