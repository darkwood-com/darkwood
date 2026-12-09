import React from 'react'
import { Article } from '../views'
import { graphql } from 'gatsby'
import { withPage } from '../helpers'

export default function ArticleTemplate({ data, location, children, pageContext: { previous, next } }) {
  const { article } = data

  const ArticlePage = withPage(Article, 'article', {
    location: location,
    title: article.frontmatter.title,
    description: article.excerpt,
    image: article.frontmatter.coverSeo.publicURL,
    type: 'article',
  })

  return <ArticlePage article={article} previous={previous} next={next}>{children}</ArticlePage>
}

export const query = graphql`
  query($id: String) {
    article: mdx(id: { eq: $id }) {
      excerpt
      frontmatter {
        title
        cover {
          childImageSharp {
            gatsbyImageData(width: 800, placeholder: DOMINANT_COLOR)
          }
          extension
          publicURL
        }
        coverSeo {
          publicURL
        }
        coverAuthor
        coverOriginalUrl
        tags
        date(formatString: "MMMM Do YYYY")
      }
    }
  }
`
