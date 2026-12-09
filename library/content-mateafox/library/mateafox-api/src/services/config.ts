import { Service } from 'typedi';
import { Repository } from 'typeorm';
import { getRepository } from '../loaders/database';
import { Config } from '../models';

@Service()
export default class ConfigService {
  private configRepository: Repository<Config>;

  constructor() {
    this.configRepository = getRepository(Config)
  }
  
  public async save(config: Config): Promise<Config> {
    return await this.configRepository.save(config);
  }

  public async findOne(id?: string | number): Promise<Config | undefined> {
    if (id === undefined) return (await this.configRepository.find({ take: 1, order: { id: 'ASC' } }))[0];
    return (await this.configRepository.findOneBy({ id: Number(id) })) ?? undefined;
  }

  public async isValid(config: Config): Promise<boolean> {
    return true
  }
  
  public async getJson(config: Config): Promise<Object> {
    return {}
  }
}
