import type { InjectionKey } from 'vue'

/** HomePage lets every block close itself into a brick at the bottom of the page. */
export interface HomeBlockControl {
    close: () => void
}

export const homeBlockControlKey: InjectionKey<HomeBlockControl> = Symbol('homeBlockControl')
