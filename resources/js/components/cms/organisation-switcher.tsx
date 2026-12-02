import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { SidebarMenu, SidebarMenuButton, SidebarMenuItem, useSidebar } from '@/components/ui/sidebar';
import { useIsMobile } from '@/hooks/use-mobile';
import { type CmsContext } from '@/types/cms';
import { Link } from '@inertiajs/react';
import { Building2, Check, ChevronsUpDown, LayoutList } from 'lucide-react';

export function OrganisationSwitcher({ cms }: { cms: CmsContext }) {
    const { state } = useSidebar();
    const isMobile = useIsMobile();
    const { organisation, role, isPlatformAdmin, organisations } = cms;
    const roleText = role?.label ?? (isPlatformAdmin ? 'Plattform-Admin' : null);

    return (
        <SidebarMenu>
            <SidebarMenuItem>
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <SidebarMenuButton
                            size="lg"
                            className="data-[state=open]:bg-sidebar-accent data-[state=open]:text-sidebar-accent-foreground"
                        >
                            <div className="bg-sidebar-primary text-sidebar-primary-foreground flex aspect-square size-8 items-center justify-center overflow-hidden rounded-md">
                                {organisation.logoPath ? (
                                    <img
                                        src={organisation.logoPath}
                                        alt=""
                                        className="size-full object-cover"
                                    />
                                ) : (
                                    <Building2 className="size-4" />
                                )}
                            </div>
                            <div className="grid flex-1 text-left text-sm leading-tight">
                                <span className="truncate font-semibold">{organisation.name}</span>
                                {roleText && <span className="text-muted-foreground truncate text-xs">{roleText}</span>}
                            </div>
                            <ChevronsUpDown className="ml-auto size-4" />
                        </SidebarMenuButton>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent
                        className="max-h-96 w-(--radix-dropdown-menu-trigger-width) min-w-64 overflow-y-auto rounded-lg"
                        align="start"
                        side={isMobile ? 'bottom' : state === 'collapsed' ? 'right' : 'bottom'}
                    >
                        <DropdownMenuLabel className="text-muted-foreground text-xs">
                            {isPlatformAdmin ? 'Alle Organisationen' : 'Deine Organisationen'}
                        </DropdownMenuLabel>
                        {organisations.map((item) => (
                            <DropdownMenuItem
                                key={item.id}
                                asChild
                            >
                                <Link
                                    href={route('cms.dashboard', { organisation: item.slug })}
                                    className="flex items-center gap-2"
                                >
                                    <span className="flex-1 truncate">{item.name}</span>
                                    {item.roleLabel && <span className="text-muted-foreground text-xs">{item.roleLabel}</span>}
                                    {item.id === organisation.id && <Check className="size-4" />}
                                </Link>
                            </DropdownMenuItem>
                        ))}
                        <DropdownMenuSeparator />
                        <DropdownMenuItem asChild>
                            <Link
                                href={route('cms.index')}
                                className="flex items-center gap-2"
                            >
                                <LayoutList className="size-4" />
                                Alle Organisationen anzeigen
                            </Link>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </SidebarMenuItem>
        </SidebarMenu>
    );
}
