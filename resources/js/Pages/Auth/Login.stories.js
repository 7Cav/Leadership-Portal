import Login from './Login.vue';

// The live sign-in page (Story 10.6), to sit beside its picked mockup: Rework/Epic 1 Access and shell/Variant 4
// Enterprise console › Sign in and Sign in · problem.
export default {
    title: 'Pages/Sign in',
    component: Login,
    parameters: { layout: 'fullscreen' },
};

export const SignIn = { name: 'Sign in' };

export const Problem = {
    name: 'Sign in · problem',
    args: { error: '7cav.us did not confirm your account. Sign-in was cancelled or your session expired.' },
};
