import Container from 'typedi';
import { DataSource, DataSourceOptions, EntityTarget, ObjectLiteral } from 'typeorm';
import config from '../config';
import { Client, Config, Contact, Folder, Program, Tag, User } from '../models';
import {ProgramClient, ProgramTag} from "../models";

export function getRepository<Entity extends ObjectLiteral>(entity: EntityTarget<Entity>) {
  return Container.get(DataSource).getRepository(entity);
}

export default async (): Promise<DataSource> => {
  const dbType = await config.get('database.type') as string;

  let connectionOptions: DataSourceOptions

  switch (dbType) {
    case 'mongodb':
      connectionOptions = {
        type: 'mongodb',
        url: await config.get('database.mongodb.connectionUrl') as string,
      };
      break;

    case 'postgresdb':
      connectionOptions = {
        type: 'postgres',
        database: await config.get('database.postgresdb.database') as string,
        host: await config.get('database.postgresdb.host') as string,
        password: await config.get('database.postgresdb.password') as string,
        port: await config.get('database.postgresdb.port') as number,
        username: await config.get('database.postgresdb.user') as string,
      };
      break;

    case 'mysqldb':
      connectionOptions = {
        type: 'mysql',
        database: await config.get('database.mysqldb.database') as string,
        host: await config.get('database.mysqldb.host') as string,
        password: await config.get('database.mysqldb.password') as string,
        port: await config.get('database.mysqldb.port') as number,
        username: await config.get('database.mysqldb.user') as string
      };
      break;

    case 'sqlite':
      connectionOptions = {
        type: 'better-sqlite3',
        database: await config.get('database.sqlite.database') as string,
      };
      break;
      
    default:
      throw new Error(`The database "${dbType}" is currently not supported!`);
  }

  const dataSource = new DataSource({
    ...connectionOptions,
    entities: [Client, Config, Contact, Folder, Program, ProgramClient, ProgramTag, Tag, User],
    synchronize: true,
    invalidWhereValuesBehavior: { null: 'throw', undefined: 'throw' },
    logging: false
  });

  await dataSource.initialize();
  Container.set(DataSource, dataSource);
  return dataSource;
};
