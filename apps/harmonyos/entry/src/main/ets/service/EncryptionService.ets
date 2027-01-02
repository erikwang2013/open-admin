/*
 * Copyright (c) 2026 erik <erik@erik.xyz> — https://erik.xyz
 */

import cryptoFramework from '@ohos.security.cryptoFramework';
import util from '@ohos.util';
import { apiService } from './ApiService';

interface PublicKeyPayload {
  public_key: string;
}

/**
 * 传输加密服务 — RSA-2048 PKCS1v1.5 公钥加密（与服务端 EncryptionService 对应）
 *
 * 登录前通过 /api/v1/auth/public-key 拉取当前公钥；
 * 任何一步失败（网络、密钥格式、算法不可用）回退明文，服务端兼容明文回退，不阻断业务。
 */
export class EncryptionService {
  private static publicKeyDer: Uint8Array | null = null;
  private static keyReady: boolean = false;
  private static loading: Promise<boolean> | null = null;

  /** 加密敏感字段；空串原样返回，失败回退明文 */
  static async encrypt(plain: string): Promise<string> {
    if (!plain) {
      return plain;
    }
    const key = await EncryptionService.ensurePublicKey();
    if (key === null) {
      return plain;
    }
    try {
      const generator = cryptoFramework.createAsyKeyGenerator('RSA2048');
      const keyPair = await generator.convertKey({ data: key }, null);
      const cipher = cryptoFramework.createCipher('RSA2048|PKCS1');
      await cipher.init(cryptoFramework.CryptoMode.ENCRYPT_MODE, keyPair.pubKey, null);
      const encoder = new util.TextEncoder();
      const encrypted = await cipher.doFinal({ data: encoder.encodeInto(plain) });
      return new util.Base64Helper().encodeToStringSync(encrypted.data);
    } catch (e) {
      return plain;
    }
  }

  private static async ensurePublicKey(): Promise<Uint8Array | null> {
    if (EncryptionService.keyReady) {
      return EncryptionService.publicKeyDer;
    }
    if (EncryptionService.loading === null) {
      EncryptionService.loading = EncryptionService.fetchPublicKey();
    }
    const pending = EncryptionService.loading;
    try {
      await pending;
    } finally {
      // 只清理自己等待的那次加载，避免覆盖稍后新建的请求
      if (EncryptionService.loading === pending) {
        EncryptionService.loading = null;
      }
    }
    return EncryptionService.publicKeyDer;
  }

  private static async fetchPublicKey(): Promise<boolean> {
    try {
      const resp = await apiService.get<PublicKeyPayload>('/api/v1/auth/public-key');
      if (resp.code !== 0 || !resp.data || !resp.data.public_key) {
        return false;
      }
      const b64 = resp.data.public_key
        .replace(/-----BEGIN PUBLIC KEY-----/g, '')
        .replace(/-----END PUBLIC KEY-----/g, '')
        .replace(/\s+/g, '');
      EncryptionService.publicKeyDer = new util.Base64Helper().decodeSync(b64);
      EncryptionService.keyReady = true;
      return true;
    } catch (e) {
      return false;
    }
  }
}
