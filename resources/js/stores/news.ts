import type { NewsCategoryModel, NewsTagModel } from '@creopse/utils'

export interface CatalogState {
  categories: NewsCategoryModel[]
  tags: NewsTagModel[]
}

export const useNewsStore = defineStore('news', {
  state: (): CatalogState => ({
    categories: [],
    tags: [],
  }),
  getters: {
    mainCategories: (state) => {
      return state.categories.filter((category) => {
        return category.parentId === null
      })
    },
    subCategories: (state) => (id: number) => {
      return state.categories.filter((category) => {
        return category.parentId === id
      })
    },
    orderedCategories: (state) => {
      const orderedCategories: NewsCategoryModel[] = []
      const categories = [...state.categories].sort((a, b) => a.name.localeCompare(b.name))

      for (const category of categories) {
        if (!category.parentId) {
          orderedCategories.push(category, ...categories.filter((c) => c.parentId === category.id))
        }
      }

      return orderedCategories
    },
    tagsByArticlesCount: (state) => {
      return [...state.tags].sort((a, b) => (b.articlesCount ?? 0) - (a.articlesCount ?? 0))
    },
  },
  actions: {},
})
