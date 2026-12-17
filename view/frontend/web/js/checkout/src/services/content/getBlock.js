import graphQlRequest from '@/services/graphQlRequest';

const query = `
  query BlueFinchCheckoutGetCmsBlock($identifiers: [String]!) {
    cmsBlocks(identifiers: $identifiers) {
      items {
        identifier
        title
        content
      }
    }
  }
`;

export default (blockId) => graphQlRequest(query, { identifiers: [blockId] })
  .then((response) => {
    const unexpectedError = response.errors?.find(
      (error) => error.extensions?.category !== 'graphql-no-such-entity',
    );

    if (unexpectedError) {
      throw new Error(unexpectedError.message);
    }

    return response.data?.cmsBlocks?.items?.find(Boolean) ?? {};
  });
