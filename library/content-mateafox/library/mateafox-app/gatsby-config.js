const projectPath = '.'
const activeEnv = process.env.GATSBY_ACTIVE_ENV || process.env.NODE_ENV || 'development'

console.log(`Using environment config: '${activeEnv}'`)

require("dotenv").config({
    quiet: true,
    path: `.env.${activeEnv}`,
})

module.exports = {
    siteMetadata: {
        title: `Mateafox`,
        siteUrl: `https://mateafox.com`,
        description: `Open mind to the world`,
        twitter: `@mateafox_com`,
    },
    mapping: {
      'Mdx.frontmatter.author': 'ContributorsYaml.name'
    },
    plugins: [
        {
            resolve: `gatsby-source-npm-package-search`,
            options: {
                keywords: [`mateafox-app`, `mateafox-flow`],
            },
        },
        `gatsby-plugin-sass`,
        'gatsby-plugin-react-helmet',
        {
            resolve: `gatsby-plugin-gtag`,
            options: {
                trackingId: process.env.GATSBY_TRACKING_ID,
                head: true,
                anonymize: false,
            },
        },
        {
            resolve: `gatsby-plugin-manifest`,
            options: {
                name: `Mateafox`,
                short_name: `Mateafox`,
                start_url: `/`,
                background_color: `#ffffff`,
                theme_color: `#007bff`,
                display: `minimal-ui`,
                icon: `src/assets/images/logo.png`,
            },
        },
        `gatsby-plugin-offline`,
        {
            resolve: `gatsby-plugin-sitemap`,
            options: {
                serialize: ({ path }) => ({
                    url: path,
                    changefreq: path === '/' ? 'daily' : 'monthly',
                    priority: path === '/' ? 1 : 0.7,
                }),
            }
        },
        {
            resolve: `gatsby-plugin-feed`,
            options: {
                query: `
                  {
                    site {
                      siteMetadata {
                        title
                        description
                        siteUrl
                      }
                    }
                    logo: file(
                      sourceInstanceName: { eq: "images" }
                      relativePath: { eq: "logo.png" }
                    ) {
                      publicURL
                    }
                  }
                `,
                feeds: [
                    {
                        title: `Mateafox Blog`,
                        query: `{
                            articles: allMdx(
                              filter: {fields: {sourceName: {eq: "blog"}}},
                              sort: {frontmatter: {date: DESC}}
                            ) {
                              nodes {
                                id
                                excerpt
                                fields {
                                  slug
                                }
                                frontmatter {
                                  title
                                  tags
                                  coverSeo {
                                    publicURL
                                    internal {
                                      mediaType
                                    }
                                    size
                                  }
                                  date
                                }
                              }
                            }
                          }
                        `,
                        output: `/blog/rss.xml`,
                        link: "https://feeds.feedburner.com/mateafox-com/blog",
                        setup: ({
                            query: {
                                site: { siteMetadata },
                                logo,
                            },
                        }) => {
                            return {
                                title: siteMetadata.title,
                                description: siteMetadata.description,
                                feed_url: siteMetadata.siteUrl + `/blog/rss.xml`,
                                site_url: siteMetadata.siteUrl,
                                image_url: siteMetadata.siteUrl + logo.publicURL,
                                generator: `Mateafox`,
                            }
                        },
                        serialize: ({ query: { site: { siteMetadata }, articles } }) => {
                            return articles.nodes.map((node) => {
                                return {
                                    title: node.frontmatter.title,
                                    description: node.excerpt,
                                    url: `${siteMetadata.siteUrl}/blog/${node.fields.slug}`,
                                    guid: `${siteMetadata.siteUrl}/blog/${node.fields.slug}`,
                                    categories: node.frontmatter.tags,
                                    date: node.frontmatter.date,
                                    enclosure: {
                                        url: siteMetadata.siteUrl + node.frontmatter.coverSeo.publicURL,
                                        size: node.frontmatter.coverSeo.size,
                                        type: node.frontmatter.coverSeo.internal.mediaType,
                                    },
                                }
                            })
                        }
                    },
                ],
            },
        },
        `gatsby-transformer-yaml`,
        `gatsby-plugin-image`,
        `gatsby-transformer-sharp`,
        `gatsby-plugin-sharp`,
        {
            resolve: `gatsby-plugin-mdx`,
            options: {
                extensions: [`.mdx`, `.md`],
                gatsbyRemarkPlugins: [`gatsby-remark-images`],
                mdxOptions: { providerImportSource: `@mdx-js/react` },
            },
        },
        {
            resolve: `gatsby-source-filesystem`,
            options: {
                path: `${projectPath}/src/assets/images`,
                name: 'images',
            },
        },
        {
          resolve: `gatsby-source-filesystem`,
          options: {
            path: `${projectPath}/src/assets/contributors`,
            name: 'contributors',
          },
        },
        {
            resolve: `gatsby-source-filesystem`,
            options: {
                path: `${projectPath}/src/assets/blog`,
                name: 'blog',
            },
        }
    ]
}
