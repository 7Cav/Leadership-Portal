import { Avatar, AvatarFallback, AvatarImage } from '.';

export default {
    title: 'UI/Avatar',
    component: Avatar,
};

// Without an image (or while it loads) the initials show; the portal's rank avatars build on this.
export const Fallback = {
    render: () => ({
        components: { Avatar, AvatarFallback },
        template: `
            <div class="flex items-center gap-3">
                <Avatar><AvatarFallback>AT</AvatarFallback></Avatar>
                <Avatar class="size-6 text-[10px]"><AvatarFallback>BS</AvatarFallback></Avatar>
                <Avatar class="size-12"><AvatarFallback>CD</AvatarFallback></Avatar>
            </div>`,
    }),
};

export const WithImage = {
    render: () => ({
        components: { Avatar, AvatarFallback, AvatarImage },
        template: `
            <Avatar>
                <AvatarImage src="/favicon.ico" alt="" />
                <AvatarFallback>7C</AvatarFallback>
            </Avatar>`,
    }),
};
