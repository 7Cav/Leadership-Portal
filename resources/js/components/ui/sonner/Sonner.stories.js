import { onMounted } from 'vue';
import { toast } from 'vue-sonner';
import 'vue-sonner/style.css';
import { Toaster } from '.';
import { Button } from '../button';
import { useTheme } from '@/composables/useTheme';

export default {
    title: 'UI/Toaster',
    component: Toaster,
    parameters: { layout: 'fullscreen' },
};

// The one toast region AppLayout mounts, following the theme toggle as it does there. A toast shows on load; the
// buttons show the other kinds.
export const Toasts = {
    render: () => ({
        components: { Toaster, Button },
        setup() {
            const { theme } = useTheme();
            onMounted(() => toast('Leave sync requested.'));

            return {
                theme,
                plain: () => toast('Saved as draft.'),
                success: () => toast.success('Report sent.'),
                warning: () => toast.warning('Two troopers have no game identity.'),
                error: () => toast.error('The forum did not answer. Try again.'),
            };
        },
        template: `
            <div class="flex flex-wrap gap-2 p-4">
                <Button variant="secondary" @click="plain">Plain</Button>
                <Button variant="secondary" @click="success">Success</Button>
                <Button variant="secondary" @click="warning">Warning</Button>
                <Button variant="secondary" @click="error">Error</Button>
            </div>
            <Toaster :theme="theme" position="bottom-right" close-button />`,
    }),
};
