<?php

namespace App\Filament;

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\GlobalCreditSales;
use App\Filament\Pages\Licensees;
use App\Filament\Pages\PartnerSettings;
use App\Filament\Resources\Courses\CourseResource;
use App\Filament\Resources\Schools\SchoolResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\School;
use App\Services\SchoolContext;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationItem;
use Filament\Support\Icons\Heroicon;
use Illuminate\Http\Request;

use function Filament\Support\original_request;

class AdminNavigation
{
    public static function build(): NavigationBuilder|bool
    {
        $courseNavigation = CourseResource::courseNavigation();
        if ($courseNavigation instanceof NavigationBuilder || ! app(SchoolContext::class)->isPlatform()) {
            return $courseNavigation;
        }

        $request = original_request();

        return once(fn (): NavigationBuilder => self::platform($request));
    }

    private static function platform(Request $request): NavigationBuilder
    {
        $school = app(SchoolContext::class)->requireCurrent();
        $partners = PartnerSettings::canAccess();
        $packages = GlobalCreditSales::canAccess();

        if ($partners && $request->routeIs(PartnerSettings::getRouteName()) && $request->filled('school') && $request->query('section', 'settings') !== 'settings') {
            $partner = School::where('operating_mode', 'licensed')->where('status', 'active')->whereKeyNot($school->id)->findOrFail($request->integer('school'));

            return (new NavigationBuilder)
                ->item(NavigationItem::make('Voltar às parceiras')->icon(Heroicon::OutlinedArrowLeft)->url(PartnerSettings::getUrl(['section' => 'schools'])))
                ->group($partner->name, [
                    self::partnerSection('schools', 'Saldo e restrições', Heroicon::OutlinedBanknotes, $partner),
                    self::partnerSection('courses', 'Cursos importados', Heroicon::OutlinedAcademicCap, $partner),
                    self::partnerSection('history', 'Extrato de créditos', Heroicon::OutlinedClipboardDocumentList, $partner),
                    self::partnerSection('invites', 'Convidar responsável', Heroicon::OutlinedEnvelope, $partner),
                ], false);
        }

        $navigation = (new NavigationBuilder)
            ->item(NavigationItem::make('Visão geral')->icon(Heroicon::OutlinedHome)
                ->activeWhen(fn (): bool => $request->routeIs(Dashboard::getRouteName()))->url(Dashboard::getUrl()))
            ->group('Licenciamento', [
                ...CourseResource::getNavigationItems(),
                NavigationItem::make('Pacotes de créditos')->icon(Heroicon::OutlinedShoppingBag)
                    ->badge($packages ? null : 'Configurar', color: 'warning')
                    ->activeWhen(fn (): bool => $request->routeIs(GlobalCreditSales::getRouteName()))
                    ->url($packages ? GlobalCreditSales::getUrl() : Dashboard::getUrl().'#licenciamento'),
                NavigationItem::make('Licenças por curso')->icon(Heroicon::OutlinedDocumentCheck)
                    ->visible(Licensees::canAccess())->activeWhen(fn (): bool => $request->routeIs(Licensees::getRouteName()))
                    ->url(Licensees::getUrl()),
            ], false);

        if ($partners) {
            $navigation->group('Parceiros', [
                self::partnerSection('schools', 'Escolas parceiras', Heroicon::OutlinedBuildingOffice2),
                self::partnerSection('invites', 'Convites', Heroicon::OutlinedEnvelope),
                self::partnerSection('settings', 'Cadastro e boas-vindas', Heroicon::OutlinedCog6Tooth),
            ], false);
        }

        return $navigation->group('Administração', [
            NavigationItem::make('Todas as escolas')->icon(Heroicon::OutlinedBuildingLibrary)
                ->activeWhen(fn (): bool => $request->routeIs(SchoolResource::getRouteBaseName().'.index', SchoolResource::getRouteBaseName().'.create'))
                ->url(SchoolResource::getUrl()),
            ...UserResource::getNavigationItems(),
            NavigationItem::make('Escola oficial')->icon(Heroicon::OutlinedCog6Tooth)
                ->activeWhen(fn (): bool => $request->routeIs(SchoolResource::getRouteBaseName().'.edit'))
                ->url(SchoolResource::getUrl('edit', ['record' => $school])),
            NavigationItem::make('Integrações')->icon(Heroicon::OutlinedPuzzlePiece)
                ->activeWhen(fn (): bool => $request->routeIs(SchoolResource::getRouteBaseName().'.integrations', SchoolResource::getRouteBaseName().'.webhook*'))
                ->url(SchoolResource::getUrl('integrations', ['record' => $school])),
            NavigationItem::make('Armazenamento')->icon(Heroicon::OutlinedCircleStack)
                ->activeWhen(fn (): bool => $request->routeIs(SchoolResource::getRouteBaseName().'.storage'))
                ->url(SchoolResource::getUrl('storage', ['record' => $school])),
        ], false);
    }

    private static function partnerSection(string $section, string $label, Heroicon $icon, ?School $partner = null): NavigationItem
    {
        $request = original_request();

        return NavigationItem::make($label)->icon($icon)
            ->activeWhen(fn (): bool => $request->routeIs(PartnerSettings::getRouteName()) && $request->query('section', 'settings') === $section)
            ->url(PartnerSettings::getUrl(['section' => $section, 'school' => $partner?->id]));
    }
}
