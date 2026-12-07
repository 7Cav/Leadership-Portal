import { onMounted } from 'vue';
import { toast } from 'vue-sonner';
import 'vue-sonner/style.css';
import { Toaster } from '.';
import { Button } from '../button';

export default {
    title: 'UI/Toaster',
    component: Toaster,
    parameters: { layout: 'fullscreen' },
};

// The one toast region AppLayout mounts. A toast shows on load; the buttons show the other kinds.
export const Toasts = {
    render: () => ({
        components: { Toaster, Button },
        setup() {
            onMounted(() => toast('Leave sync requested.'));

            return {
                plain: () => toast('Saved as draft.'),
                success: () => toast.success('Report sent.'),
                warning: () => toast.warning('Two troopers have no game identity.'),
                error: () => toast.error('The forum did not answer. Try again.'),
            };
        },
        template: `
            <div class="flex flex-wrap gap-2 p-4">
                <Button variant="outline" @click="plain">Plain</Button>
                <Button variant="outline" @click="success">Success</Button>
                <Button variant="outline" @click="warning">Warning</Button>
                <Button variant="outline" @click="error">Error</Button>
            </div>
            <Toaster position="bottom-right" close-button />`,
    }),
};
