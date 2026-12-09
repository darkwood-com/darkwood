import { expressjwt } from 'express-jwt';
import config from '../../config';
import { Request } from 'express';

/**
 * We are assuming that the JWT will come in a header with the form
 *
 * Authorization: Bearer ${JWT}
 *
 */
const getTokenFromHeader = (req: Request) => {
  const authorization = req.get('mateafox-authorization');
  if (!authorization) return undefined;
  const [scheme, token] = authorization.split(' ');
  return scheme === 'Bearer' ? token : undefined;
};

export default expressjwt({
  secret: config.get('jwtSecret'),
  algorithms: ['HS256'],
  requestProperty: 'token',
  getToken: getTokenFromHeader,
  credentialsRequired: false,
});
